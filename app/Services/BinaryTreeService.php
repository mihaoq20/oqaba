<?php

namespace App\Services;

use App\Contracts\NetworkStructureInterface;
use App\Models\BinaryTree;
use App\Models\User;
use App\Support\MoneyMath;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class BinaryTreeService implements NetworkStructureInterface
{
    /**
     * Hard cap for any tree traversal (master prompt §23 «cycle-safe»).
     * No walk may visit more than this many nodes, regardless of data.
     */
    public const MAX_DEPTH = 10;

    public function __construct(
        protected RateResolverService $rates,
    ) {}

    public function slug(): string
    {
        return 'binary';
    }

    /**
     * OI-5 — compute the structure-specific volume bonuses (pair + balance)
     * for the buyer's order. Returns a collection of bonus entries for the
     * reward engine to credit (subject to the per-order cap).
     *
     * @param  float|string  $amount  The order's final amount (exact decimal).
     * @return Collection<int, array{user_id: int, amount: string, type: string, description: string}>
     */
    public function volumeBonuses(User $buyer, float|string $amount): Collection
    {
        $updates = $this->addVolume($buyer, $amount);
        $bonuses = collect();

        foreach ($updates as $u) {
            $pair = $this->pairBonusDelta(
                $u['old_left'], $u['old_right'], $u['new_left'], $u['new_right'],
                $this->rates->rate('pair_bonus_percent', 0)
            );
            if (MoneyMath::compare($pair, '0') > 0) {
                $bonuses->push([
                    'user_id'     => $u['user_id'],
                    'amount'      => $pair,
                    'type'        => 'pair_bonus',
                    'description' => 'پاداش جفت سفارش',
                ]);
            }

            $balance = $this->balanceBonusDelta(
                $u['old_left'], $u['old_right'], $u['new_left'], $u['new_right'],
                $this->rates->rate('balance_bonus_percent', 0)
            );
            if (MoneyMath::compare($balance, '0') > 0) {
                $bonuses->push([
                    'user_id'     => $u['user_id'],
                    'amount'      => $balance,
                    'type'        => 'balance_bonus',
                    'description' => 'پاداش تعادل سفارش',
                ]);
            }
        }

        return $bonuses;
    }

    /**
     * Place a user in the binary tree under their sponsor (idempotent).
     *
     * If the user already has a node it is returned unchanged. Without a
     * sponsor the user becomes the root. Otherwise the sponsor is placed
     * first and the user is slotted into the sponsor's weaker branch.
     */
    public function place(User $user, ?User $sponsor = null): BinaryTree
    {
        if ($existing = BinaryTree::where('user_id', $user->id)->first()) {
            return $existing;
        }

        if (! $sponsor) {
            return BinaryTree::create([
                'user_id' => $user->id,
                'parent_id' => null,
                'position' => 'root',
                'level' => 0,
            ]);
        }

        $sponsorNode = $this->place($sponsor);
        [$parentId, $position] = $this->findSlot($sponsorNode);

        return BinaryTree::create([
            'user_id' => $user->id,
            'parent_id' => $parentId,
            'position' => $position,
            'level' => $this->levelOf($parentId) + 1,
        ]);
    }

    /**
     * Find the placement slot under a parent node, filling the weaker branch.
     *
     * Preference order at each node: empty left, then empty right, otherwise
     * descend into the child with the lower total subtree volume.
     *
     * @return array{0: int, 1: string} [parent_id, position]
     */
    public function findSlot(BinaryTree $parent, array $visited = []): array
    {
        if (count($visited) >= self::MAX_DEPTH || isset($visited[$parent->id])) {
            // Cycle guard (§23): the tree data is corrupt — fail loudly instead
            // of recursing forever.
            throw new \RuntimeException('درخت باینری در حالت چرخه است؛ جای‌گذاری امکان‌پذیر نیست.');
        }

        if (! $parent->hasLeftChild()) {
            return [$parent->id, 'left'];
        }

        if (! $parent->hasRightChild()) {
            return [$parent->id, 'right'];
        }

        $left = $parent->leftChild()->first();
        $right = $parent->rightChild()->first();

        $leftTotal = $this->subtreeVolume($left);
        $rightTotal = $this->subtreeVolume($right);

        return $this->findSlot(
            MoneyMath::compare($leftTotal, $rightTotal) <= 0 ? $left : $right,
            $visited + [$parent->id => true]
        );
    }

    /**
     * Total volume of a node's subtree (personal + both legs), exact decimal.
     */
    protected function subtreeVolume(BinaryTree $node): string
    {
        return MoneyMath::add(
            MoneyMath::add((string) $node->personal_volume, (string) $node->left_volume),
            (string) $node->right_volume
        );
    }

    /**
     * Compute a node's level by walking up to the root (cycle-safe).
     */
    protected function levelOf(int $nodeId): int
    {
        $level = 0;
        $current = BinaryTree::find($nodeId);
        $visited = [$nodeId => true];

        while ($current && $current->parent_id && $level < self::MAX_DEPTH) {
            $parentId = (int) $current->parent_id;
            if (isset($visited[$parentId])) {
                break; // cycle guard
            }
            $visited[$parentId] = true;
            $current = BinaryTree::find($parentId);
            $level++;
        }

        return $level;
    }

    /**
     * The upline (ancestors) of a user, nearest first, up to $depth (cycle-safe).
     *
     * @return Collection<int, User>
     */
    public function upline(User $user, int $depth = 7): Collection
    {
        $node = BinaryTree::where('user_id', $user->id)->first();

        if (! $node) {
            return collect();
        }

        $depth = min(max(1, $depth), self::MAX_DEPTH);

        $upline = collect();
        $current = $node->parent;
        $visited = [(int) $node->id => true];
        $count = 0;

        while ($current && $count < $depth) {
            if (isset($visited[(int) $current->id])) {
                break; // cycle guard (A→B→A …)
            }
            $visited[(int) $current->id] = true;
            $upline->push($current->user);
            $current = $current->parent;
            $count++;
        }

        return $upline;
    }

    /**
     * Add purchase volume to a user's node and propagate it up the tree.
     *
     * Race-safe (§23 scenario 17): the whole read→increment walk happens in
     * one transaction with the ancestor rows locked in a CONSISTENT order
     * (ascending id), so two concurrent orders from the same buyer each see
     * the other's committed volume — pair/balance deltas are never computed
     * twice from the same stale leg values.
     *
     * Returns one entry per affected ancestor with the old/new leg volumes
     * (exact decimal strings) so the reward engine can compute pair & balance
     * deltas.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function addVolume(User $user, float|string $amount): Collection
    {
        $amount = MoneyMath::normalize($amount);

        $node = BinaryTree::where('user_id', $user->id)->first();

        if (! $node) {
            return collect();
        }

        // Read-only walk to collect the ancestor chain (cycle-safe).
        $chain = [];
        $child = $node;
        $parent = $node->parent;
        $visited = [(int) $node->id => true];

        while ($parent) {
            if (isset($visited[(int) $parent->id])) {
                break; // cycle guard — never propagate into a loop twice
            }
            $visited[(int) $parent->id] = true;
            $chain[] = ['child' => $child, 'parent' => $parent];
            $child = $parent;
            $parent = $parent->parent;
        }

        $updates = collect();

        return DB::transaction(function () use ($node, $chain, $amount, $updates) {
            $node->increment('personal_volume', $amount);

            // Lock every touched row in ascending-id order (stable global
            // order ⇒ concurrent transactions cannot deadlock).
            $ids = [(int) $node->id];
            foreach ($chain as $link) {
                $ids[] = (int) $link['parent']->id;
            }
            $locked = BinaryTree::whereIn('id', $ids)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            foreach ($chain as $link) {
                $childRow = $locked->get((int) $link['child']->id);
                $parentRow = $locked->get((int) $link['parent']->id);
                $leg = $childRow->position === 'left' ? 'left' : 'right';
                $column = $leg . '_volume';

                $oldLeft = (string) $parentRow->left_volume;
                $oldRight = (string) $parentRow->right_volume;

                $newLeft = $leg === 'left' ? MoneyMath::add($oldLeft, $amount) : $oldLeft;
                $newRight = $leg === 'right' ? MoneyMath::add($oldRight, $amount) : $oldRight;

                BinaryTree::where('id', $parentRow->id)->increment($column, $amount);

                $updates->push([
                    'node_id' => $parentRow->id,
                    'user_id' => $parentRow->user_id,
                    'leg' => $leg,
                    'old_left' => $oldLeft,
                    'old_right' => $oldRight,
                    'new_left' => $newLeft,
                    'new_right' => $newRight,
                ]);
            }

            return $updates;
        });
    }

    /**
     * Pair bonus delta: earned when the matched (weaker) leg volume grows.
     *
     * Pure function of the leg volumes (exact decimal strings in/out,
     * §14 rule 14 — no float math) — safe to unit test in isolation.
     */
    public function pairBonusDelta(
        float|string $oldLeft,
        float|string $oldRight,
        float|string $newLeft,
        float|string $newRight,
        int|string $ratePercent
    ): string {
        $oldMin = $this->min((string) $oldLeft, (string) $oldRight);
        $newMin = $this->min((string) $newLeft, (string) $newRight);
        $delta = MoneyMath::sub($newMin, $oldMin);

        if (MoneyMath::compare($delta, '0') <= 0) {
            return '0.00';
        }

        return MoneyMath::percent($delta, (string) $ratePercent);
    }

    /**
     * Balance bonus delta: earned when the imbalance between the two legs
     * shrinks (i.e. the weaker leg is filled).
     *
     * Pure function of the leg volumes (exact decimal strings in/out,
     * §14 rule 14 — no float math) — safe to unit test in isolation.
     */
    public function balanceBonusDelta(
        float|string $oldLeft,
        float|string $oldRight,
        float|string $newLeft,
        float|string $newRight,
        int|string $ratePercent
    ): string {
        $oldImbalance = $this->absDiff((string) $oldLeft, (string) $oldRight);
        $newImbalance = $this->absDiff((string) $newLeft, (string) $newRight);
        $reduction = MoneyMath::sub($oldImbalance, $newImbalance);

        if (MoneyMath::compare($reduction, '0') <= 0) {
            return '0.00';
        }

        return MoneyMath::percent($reduction, (string) $ratePercent);
    }

    /**
     * Smaller of two exact-decimal strings.
     */
    protected function min(string $a, string $b): string
    {
        return MoneyMath::compare($a, $b) <= 0 ? $a : $b;
    }

    /**
     * |a − b| with exact decimal math.
     */
    protected function absDiff(string $a, string $b): string
    {
        return MoneyMath::compare($a, $b) >= 0
            ? MoneyMath::sub($a, $b)
            : MoneyMath::sub($b, $a);
    }
}
