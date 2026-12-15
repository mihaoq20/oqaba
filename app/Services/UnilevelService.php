<?php

namespace App\Services;

use App\Contracts\NetworkStructureInterface;
use App\Models\Referral;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * OI-5 — Unilevel structure (skeleton, zero rates).
 *
 * The Unilevel structure is a single-chain upline: each member has one
 * direct sponsor, and commissions flow up the chain (typically 3–12 levels).
 *
 * This implementation is a SKELETON with zero rates — it is registered in
 * the `network_structures` registry and can be activated via settings, but
 * all bonus calculations return zero until the owner approves rates (§13.1)
 * and the full Unilevel engine is built out.
 *
 * The upline walk reuses the `referrals` table (single referrer chain),
 * which is the natural data model for a Unilevel structure.
 */
class UnilevelService implements NetworkStructureInterface
{
    public function slug(): string
    {
        return 'unilevel';
    }

    /**
     * Place a user in the Unilevel structure (idempotent).
     *
     * In a full implementation this would write a placement row. The
     * skeleton is a no-op — the existing `referrals` table already tracks
     * the sponsor relationship, so no additional placement is needed.
     */
    public function place(User $user, ?User $sponsor = null)
    {
        // No-op: the referral relationship is already stored in `referrals`.
        // A full Unilevel implementation would create a structure-specific
        // placement row here.
        return null;
    }

    /**
     * The upline (ancestors) of a user via the referral chain.
     *
     * Walks the `referred_by` pointer up to $depth levels (cycle-safe).
     */
    public function upline(User $user, int $depth = 7): Collection
    {
        $upline = collect();
        $cursor = $user;
        $visited = [(int) $user->id => true];
        $count = 0;

        while ($cursor->referred_by && $count < min($depth, 25)) {
            $parentId = (int) $cursor->referred_by;

            if (isset($visited[$parentId])) {
                break; // cycle guard
            }
            $visited[$parentId] = true;

            $parent = User::find($parentId);
            if (! $parent) {
                break;
            }

            $upline->push($parent);
            $cursor = $parent;
            $count++;
        }

        return $upline;
    }

    /**
     * Structure-specific volume bonuses.
     *
     * Returns an empty collection (zero rates) — the Unilevel commission
     * engine is not yet implemented. Generic bonuses (sponsor, depth,
     * first/repeat, referral) are still handled by the reward engine.
     */
    public function volumeBonuses(User $buyer, float|string $amount): Collection
    {
        return collect();
    }
}