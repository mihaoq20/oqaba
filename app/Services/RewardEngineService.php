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
        protected FraudCheckService $fraud,
        protected RateResolverService $rates,
        protected StructureResolverService $structures,
    ) {}

    /**
     * Process all rewards for a paid order.
     *
     * Updates the binary tree with the order volume, then credits every
     * applicable reward to the buyer and their upline. Returns a summary.
     *
     * @return array{credited: string, rewards: int}
     */
    public function processOrder(Order $order): array
    {
        $buyer = $order->user;
        $amount = MoneyMath::normalize($order->final_amount);
        $base = $amount;

        // OI-2 anti-fraud gate: detect a self-cash-out and SUPPRESS the payout
        // before any Reward / PayoutLedger is written (D12: no ledger entry).
        $fraud = $this->fraud->evaluate($buyer);
        if ($fraud['reasons']) {
            $order->forceFill(['suspicious' => true, 'fraud_reasons' => $fraud['reasons']]);

            // Save WITHOUT firing model events: the OrderObserver's `updated`
            // hook would otherwise re-enter processOrder (re-entrancy) and loop
            // forever. The flag is a terminal state for this order and needs no
            // events, so suppress them for this single save.
            Order::withoutEvents(fn () => $order->save());

            return ['credited' => '0.00', 'rewards' => 0];
        }

        // Place the buyer in the active structure under their sponsor (idempotent).
        $structure = $this->structures->active();
        $sponsor = $buyer->referred_by ? User::find($buyer->referred_by) : null;
        $structure->place($buyer, $sponsor);

        $credited = '0.00';
        $count = 0;

        // 1. Structure-specific volume bonuses (pair/balance for binary;
        //    empty for zero-rate skeletons like Unilevel / Three-Tier).
        foreach ($structure->volumeBonuses($buyer, $amount) as $bonus) {
            $ancestor = User::find($bonus['user_id']);
            if (! $ancestor) {
                continue;
            }

            $payable = $this->creditCapped($ancestor, $bonus['amount'], $bonus['type'], $order, "{$bonus['description']} #{$order->id}", $credited);
            if (MoneyMath::compare($payable, '0') > 0) {
                $credited = MoneyMath::add($credited, $payable);
                $count++;
            }
        }

        // 2. Sponsor bonus (direct sponsor).
        $sponsor = $this->directSponsor($buyer);
        if ($sponsor) {
            $bonus = $this->percent($base, 'sponsor_bonus_percent');
            if (MoneyMath::compare($bonus, '0') > 0) {
                $payable = $this->creditCapped($sponsor, $bonus, 'sponsor_bonus', $order, "پاداش اسپانسر سفارش #{$order->id}", $credited);
                if (MoneyMath::compare($payable, '0') > 0) {
                    $credited = MoneyMath::add($credited, $payable);
                    $count++;
                }
            }
        }

        // 3. Depth bonus (upline levels 2..N, skipping the direct sponsor).
        $depthLevels = max(1, (int) $this->rate('depth_bonus_levels', 7));
        foreach ($structure->upline($buyer, $depthLevels)->slice(1) as $ancestor) {
            $bonus = $this->percent($base, 'depth_bonus_percent');
            if (MoneyMath::compare($bonus, '0') > 0) {
                $payable = $this->creditCapped($ancestor, $bonus, 'depth_bonus', $order, "پاداش عمق سفارش #{$order->id}", $credited);
                if (MoneyMath::compare($payable, '0') > 0) {
                    $credited = MoneyMath::add($credited, $payable);
                    $count++;
                }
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
                $payable = $this->creditCapped($buyer, $bonus, 'first_purchase_bonus', $order, 'پاداش خرید اول', $credited);
                if (MoneyMath::compare($payable, '0') > 0) {
                    $credited = MoneyMath::add($credited, $payable);
                    $count++;
                }
            }
        } else {
            $bonus = $this->percent($base, 'repeat_purchase_bonus_percent');
            if (MoneyMath::compare($bonus, '0') > 0) {
                $payable = $this->creditCapped($buyer, $bonus, 'repeat_purchase_bonus', $order, 'پاداش خرید تکراری', $credited);
                if (MoneyMath::compare($payable, '0') > 0) {
                    $credited = MoneyMath::add($credited, $payable);
                    $count++;
                }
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
                    $payable = $this->creditCapped($referrer, $bonus, 'referral_bonus', $order, "پاداش معرفی سفارش #{$order->id}", $credited);
                    if (MoneyMath::compare($payable, '0') > 0) {
                        $credited = MoneyMath::add($credited, $payable);
                        $count++;
                    }
                }
            }
        }

        return ['credited' => $credited, 'rewards' => $count];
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

        // Exact decimal string straight through — no float round-trip (§14 rule 14).
        ProcessReward::dispatch($user->id, $order?->id, $type, MoneyMath::normalize($amount), $description, $key);
    }

    /**
     * Credit a reward subject to the per-order payout cap (سقف پاداش §۲۳-۱۸)
     * and the order-volume budget (کفایت بودجه §۲۳-۱۹).
     *
     * By default rewards may never exceed the order's final amount: the payout
     * is clamped to the order's remaining budget, and once the cap is reached
     * no further reward for that order is paid (logged, not thrown). This is a
     * pure safety invariant — no treasury model, no owner decision — that
     * prevents a single order from funding rewards greater than its volume.
     *
     * @return string The amount actually paid (0.00 when fully capped).
     */
    protected function creditCapped(
        User $user, string $amount, string $type, Order $order, string $description, string $creditedSoFar
    ): string {
        $remaining = MoneyMath::sub($this->perOrderPayoutCap($order), $creditedSoFar);

        if (MoneyMath::compare($remaining, '0') <= 0) {
            \Log::warning('Reward capped: per-order payout limit reached', [
                'order' => $order->id, 'type' => $type, 'user' => $user->id, 'requested' => $amount,
            ]);

            return '0.00';
        }

        $payable = MoneyMath::compare($amount, $remaining) <= 0 ? $amount : $remaining;
        $this->credit($user, $payable, $type, $order, $description);

        return $payable;
    }

    /**
     * Maximum total reward payout allowed for a single order.
     *
     * Configurable via the `max_reward_percent_of_order` setting (default 100):
     * by default the total payout on an order cannot exceed the order's final
     * amount (the incoming volume) — the standard anti-pyramid guard.
     */
    protected function perOrderPayoutCap(Order $order): string
    {
        $percent = max(0, min((int) $this->rate('max_reward_percent_of_order', 100), 1000));

        return MoneyMath::percent(MoneyMath::normalize($order->final_amount), (string) $percent);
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
     * Read a reward rate from settings as an exact decimal string (0 if missing).
     *
     * Approved rates may legitimately be fractional (e.g. 3.5%), so the value
     * is NEVER cast to int — that would silently truncate the rate and
     * mis-calculate payouts (§14 rule 14: exact decimals, no float/imprecise).
     * Non-numeric garbage falls back to 0 rather than producing a bad payout.
     */
    protected function rate(string $key, string|int $default = 0): string
    {
        // OI-3: resolve from the active versioned rate set first, then the
        // legacy `settings` map, then the default (keeps the historical flow).
        return $this->rates->rate($key, $default);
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

