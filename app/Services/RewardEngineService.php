<?php

namespace App\Services;

use App\Jobs\ProcessReward;
use App\Models\BinaryTree;
use App\Models\Order;
use App\Models\Referral;
use App\Models\Setting;
use App\Models\User;
use App\Support\MoneyMath;

class RewardEngineService
{
    /**
     * The 21 reward types supported by the platform.
     *
     * @var array<int, string>
     */
    public const REWARD_TYPES = [
        'pair_bonus',
        'balance_bonus',
        'sponsor_bonus',
        'depth_bonus',
        'direct_sales_bonus',
        'team_bonus',
        'volume_bonus',
        'referral_bonus',
        'first_purchase_bonus',
        'repeat_purchase_bonus',
        'daily_bonus',
        'weekly_bonus',
        'monthly_bonus',
        'event_bonus',
        'special_bonus',
        'level_up_bonus',
        'gift_bonus',
        'loyalty_bonus',
        'profile_completion_bonus',
        'activation_bonus',
        'rank_bonus',
    ];

    /**
     * Cached settings for the current request.
     *
     * @var array<string, mixed>|null
     */
    protected ?array $settings = null;

    public function __construct(
        protected BinaryTreeService $binaryTree,
    ) {}

    /**
     * Process all rewards for a paid order.
     *
     * Updates the binary tree with the order volume, then credits every
     * applicable reward to the buyer and their upline. Returns a summary.
     *
     * @return array{credited: float, rewards: int}
     */
    public function processOrder(Order $order): array
    {
        $buyer = $order->user;
        $amount = (float) $order->final_amount;
        $base = MoneyMath::normalize($order->final_amount);

        // Place the buyer in the binary tree under their sponsor (idempotent).
        $sponsor = $buyer->referred_by ? User::find($buyer->referred_by) : null;
        $this->binaryTree->place($buyer, $sponsor);

        $credited = '0.00';
        $count = 0;

        // 1. Binary tree: pair & balance bonuses for each affected ancestor.
        foreach ($this->binaryTree->addVolume($buyer, $amount) as $u) {
            $ancestor = User::find($u['user_id']);
            if (! $ancestor) {
                continue;
            }

            $pair = $this->binaryTree->pairBonusDelta(
                $u['old_left'], $u['old_right'], $u['new_left'], $u['new_right'],
                $this->rate('pair_bonus_percent')
            );
            if ($pair > 0) {
                $this->credit($ancestor, $pair, 'pair_bonus', $order, "پاداش جفت سفارش #{$order->id}");
                $credited = MoneyMath::add($credited, (string) $pair);
                $count++;
            }

            $balance = $this->binaryTree->balanceBonusDelta(
                $u['old_left'], $u['old_right'], $u['new_left'], $u['new_right'],
                $this->rate('balance_bonus_percent')
            );
            if ($balance > 0) {
                $this->credit($ancestor, $balance, 'balance_bonus', $order, "پاداش تعادل سفارش #{$order->id}");
                $credited = MoneyMath::add($credited, (string) $balance);
                $count++;
            }
        }

        // 2. Sponsor bonus (direct sponsor).
        $sponsor = $this->directSponsor($buyer);
        if ($sponsor) {
            $bonus = $this->percent($base, 'sponsor_bonus_percent');
            if (MoneyMath::compare($bonus, '0') > 0) {
                $this->credit($sponsor, $bonus, 'sponsor_bonus', $order, "پاداش اسپانسر سفارش #{$order->id}");
                $credited = MoneyMath::add($credited, $bonus);
                $count++;
            }
        }

        // 3. Depth bonus (upline levels 2..N, skipping the direct sponsor).
        $depthLevels = max(1, $this->rate('depth_bonus_levels', 7));
        foreach ($this->binaryTree->upline($buyer, $depthLevels)->slice(1) as $ancestor) {
            $bonus = $this->percent($base, 'depth_bonus_percent');
            if (MoneyMath::compare($bonus, '0') > 0) {
                $this->credit($ancestor, $bonus, 'depth_bonus', $order, "پاداش عمق سفارش #{$order->id}");
                $credited = MoneyMath::add($credited, $bonus);
                $count++;
            }
        }

        // 4. First / repeat purchase bonus (the buyer).
        $priorPaid = Order::where('user_id', $buyer->id)
            ->where('payment_status', 'paid')
            ->where('id', '!=', $order->id)
            ->count();

        if ($priorPaid === 0) {
            $bonus = $this->percent($base, 'first_purchase_bonus_percent');
            if (MoneyMath::compare($bonus, '0') > 0) {
                $this->credit($buyer, $bonus, 'first_purchase_bonus', $order, 'پاداش خرید اول');
                $credited = MoneyMath::add($credited, $bonus);
                $count++;
            }
        } else {
            $bonus = $this->percent($base, 'repeat_purchase_bonus_percent');
            if (MoneyMath::compare($bonus, '0') > 0) {
                $this->credit($buyer, $bonus, 'repeat_purchase_bonus', $order, 'پاداش خرید تکراری');
                $credited = MoneyMath::add($credited, $bonus);
                $count++;
            }
        }

        // 5. Referral bonus (referrer, when different from the direct sponsor).
        $referral = Referral::where('referred_id', $buyer->id)
            ->whereIn('status', ['accepted', 'completed'])
            ->first();
        if ($referral && $referral->referrer_id !== $sponsor?->id) {
            $referrer = User::find($referral->referrer_id);
            if ($referrer) {
                $bonus = $this->percent($base, 'referral_bonus_percent');
                if (MoneyMath::compare($bonus, '0') > 0) {
                    $this->credit($referrer, $bonus, 'referral_bonus', $order, "پاداش معرفی سفارش #{$order->id}");
                    $credited = MoneyMath::add($credited, $bonus);
                    $count++;
                }
            }
        }

        return ['credited' => (float) $credited, 'rewards' => $count];
    }

    /**
     * Credit a reward to a user by dispatching a ProcessReward job.
     */
    public function credit(User $user, float|string $amount, string $type, ?Order $order, string $description): void
    {
        // Deterministic per (order, user, type) key => replay-safe credit (§14 rule 13).
        $key = $order
            ? "reward:{$order->id}:{$user->id}:{$type}"
            : "manual:{$user->id}:{$type}:" . now()->timestamp;

        ProcessReward::dispatch($user->id, $order?->id, $type, (float) MoneyMath::normalize($amount), $description, $key);
    }

    /**
     * The buyer's direct sponsor (parent node in the binary tree).
     */
    protected function directSponsor(User $buyer): ?User
    {
        $node = BinaryTree::where('user_id', $buyer->id)->first();

        if (! $node || ! $node->parent_id) {
            return null;
        }

        return User::find($node->parent->user_id);
    }

    /**
     * Compute a percentage of an amount from a settings rate (exact decimals).
     */
    protected function percent(float|string $amount, string $key): string
    {
        return MoneyMath::percent(MoneyMath::normalize($amount), (string) $this->rate($key));
    }

    /**
     * Read a reward rate from settings (0 if missing).
     */
    protected function rate(string $key, int $default = 0): int
    {
        $value = $this->settings()[$key] ?? null;

        return $value !== null ? (int) $value : $default;
    }

    /**
     * All settings, cached for the request.
     *
     * @return array<string, mixed>
     */
    protected function settings(): array
    {
        if ($this->settings === null) {
            $this->settings = Setting::allCached();
        }

        return $this->settings;
    }
}

