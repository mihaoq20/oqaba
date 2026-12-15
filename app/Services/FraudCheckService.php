<?php

namespace App\Services;

use App\Models\BinaryTree;
use App\Models\Referral;
use App\Models\User;

/**
 * OI-2 — anti-fraud checks for the reward path.
 *
 * A user is *fraud-dependent* on another when they control the same real-world
 * identity (shared `phone`/`email`) or own each other's referral link. The
 * reward engine's upline is exactly the set of users who would be PAID for an
 * order (binary-tree ancestors + the `Referral` referrer), so the check reduces
 * to: if any user in my upline is fraud-dependent on me, the payout is suspicious.
 *
 * This single predicate covers the required patterns:
 *  - self-purchase (buyer is their own ancestor / referrer), and
 *  - buying stock of a fraud-dependent upline (shared phone/email, or self-owned
 *    upline via a circular referral link).
 */
class FraudCheckService
{
    /** Safety bound for the binary-tree ancestor walk (prevents cycle loops). */
    private const MAX_ANCESTORS = 25;

    /**
     * Evaluate a buyer's order for self-cash-out fraud.
     *
     * @return array{reasons: string[], upline: int[]}  human-readable reasons + the upline examined
     */
    public function evaluate(User $buyer): array
    {
        $upline = $this->uplineUserIds($buyer);
        $reasons = [];

        if ($this->isSelfPurchase($buyer)) {
            $reasons[] = 'self_purchase';

            // A self-referral record (the buyer referred themselves) is the
            // sharpest self-cash-out form — record it distinctly so a reviewer
            // can act on it (OI-2).
            if (Referral::query()->where('referred_id', $buyer->id)
                ->where('referrer_id', $buyer->id)->exists()) {
                $reasons[] = 'self_referral';
            }
        }

        foreach ($upline as $uplineId) {
            $uplineUser = User::find($uplineId);
            if (! $uplineUser || $uplineUser->id === $buyer->id) {
                continue;
            }

            $sharesPhone = (bool) $buyer->phone && $uplineUser->phone === $buyer->phone;
            $sharesEmail = (bool) $buyer->email && $uplineUser->email === $buyer->email;
            $buyerOwnsUplineLink = (int) $uplineUser->referred_by === (int) $buyer->id;

            if ($sharesPhone || $sharesEmail || $buyerOwnsUplineLink) {
                $reasons[] = 'upline_shares_identity';
                break;
            }
        }

        return ['reasons' => array_values(array_unique($reasons)), 'upline' => $upline];
    }

    /**
     * The users who would be paid for this buyer's order: binary-tree ancestors
     * (bounded walk, self-parent excluded) plus the referral referrer (self excluded).
     *
     * @return int[]
     */
    public function uplineUserIds(User $buyer): array
    {
        $upline = [];
        $cursor = (int) $buyer->id;

        for ($i = 0; $i < self::MAX_ANCESTORS; $i++) {
            $parent = BinaryTree::query()
                ->where('user_id', $cursor)
                ->where('parent_id', '!=', $cursor)
                ->value('parent_id');

            if ($parent === null) {
                break;
            }

            $upline[] = (int) $parent;
            $cursor = (int) $parent;
        }

        $referrer = Referral::query()
            ->where('referred_id', $buyer->id)
            ->whereIn('status', ['accepted', 'completed'])
            ->where('referrer_id', '!=', $buyer->id)
            ->value('referrer_id');

        if ($referrer !== null) {
            $upline[] = (int) $referrer;
        }

        return array_values(array_unique($upline));
    }

    /**
     * Buyer is their own ancestor / referrer: self-parent in the binary tree,
     * self-refer via `referred_by`, or a self-referral record.
     */
    public function isSelfPurchase(User $buyer): bool
    {
        if (BinaryTree::query()->where('user_id', $buyer->id)->where('parent_id', $buyer->id)->exists()) {
            return true;
        }

        if ((int) ($buyer->referred_by ?? 0) === (int) $buyer->id) {
            return true;
        }

        return Referral::query()->where('referred_id', $buyer->id)->where('referrer_id', $buyer->id)->exists();
    }
}