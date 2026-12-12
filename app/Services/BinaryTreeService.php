<?php

namespace App\Services;

use App\Models\BinaryTree;
use App\Models\User;
use Illuminate\Support\Collection;

class BinaryTreeService
{
    /**
     * Hard cap for any tree traversal (master prompt §23 «cycle-safe»).
     * No walk may visit more than this many nodes, regardless of data.
     */
    public const MAX_DEPTH = 10;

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

        return $this->findSlot($leftTotal <= $rightTotal ? $left : $right, $visited + [$parent->id => true]);
    }

    /**
     * Total volume of a node's subtree (personal + both legs).
     */
    protected function subtreeVolume(BinaryTree $node): float
    {
        return (float) $node->personal_volume
            + (float) $node->left_volume
            + (float) $node->right_volume;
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
     * Returns one entry per affected ancestor with the old/new leg volumes so
     * the reward engine can compute pair & balance deltas.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function addVolume(User $user, float $amount): Collection
    {
        $node = BinaryTree::where('user_id', $user->id)->first();

        if (! $node) {
            return collect();
        }

        $node->increment('personal_volume', $amount);

        $updates = collect();
        $child = $node;
        $parent = $node->parent;
        $visited = [(int) $node->id => true];

        while ($parent) {
            if (isset($visited[(int) $parent->id])) {
                break; // cycle guard — never propagate into a loop twice
            }
            $visited[(int) $parent->id] = true;
            $leg = $child->position === 'left' ? 'left' : 'right';
            $column = $leg . '_volume';

            $oldLeft = (float) BinaryTree::where('id', $parent->id)->value('left_volume');
            $oldRight = (float) BinaryTree::where('id', $parent->id)->value('right_volume');

            $newLeft = $leg === 'left' ? $oldLeft + $amount : $oldLeft;
            $newRight = $leg === 'right' ? $oldRight + $amount : $oldRight;

            BinaryTree::where('id', $parent->id)->increment($column, $amount);

            $updates->push([
                'node_id' => $parent->id,
                'user_id' => $parent->user_id,
                'leg' => $leg,
                'old_left' => $oldLeft,
                'old_right' => $oldRight,
                'new_left' => $newLeft,
                'new_right' => $newRight,
            ]);

            $child = $parent;
            $parent = $parent->parent;
        }

        return $updates;
    }

    /**
     * Pair bonus delta: earned when the matched (weaker) leg volume grows.
     *
     * Pure function of the leg volumes — safe to unit test in isolation.
     */
    public function pairBonusDelta(float $oldLeft, float $oldRight, float $newLeft, float $newRight, int $ratePercent): float
    {
        $delta = min($newLeft, $newRight) - min($oldLeft, $oldRight);

        return $delta > 0 ? round($delta * ($ratePercent / 100), 2) : 0.0;
    }

    /**
     * Balance bonus delta: earned when the imbalance between the two legs
     * shrinks (i.e. the weaker leg is filled).
     *
     * Pure function of the leg volumes — safe to unit test in isolation.
     */
    public function balanceBonusDelta(float $oldLeft, float $oldRight, float $newLeft, float $newRight, int $ratePercent): float
    {
        $reduction = abs($oldLeft - $oldRight) - abs($newLeft - $newRight);

        return $reduction > 0 ? round($reduction * ($ratePercent / 100), 2) : 0.0;
    }
}
