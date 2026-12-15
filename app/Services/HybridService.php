<?php

namespace App\Services;

use App\Contracts\NetworkStructureInterface;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * OI-5 — Hybrid structure (skeleton, zero rates).
 *
 * The Hybrid structure combines two or more structures (e.g. Binary +
 * Unilevel). The active components are defined in the `network_structures.config`
 * JSON (e.g. `{"components": ["binary", "unilevel"]}`).
 *
 * This implementation is a SKELETON with zero rates — it is registered in
 * the `network_structures` registry and can be activated via settings, but
 * all bonus calculations return zero until the owner approves rates (§13.1)
 * and the full Hybrid engine is built out (delegating to sub-structure services).
 *
 * The upline walk reuses the `referrals` table (single referrer chain).
 */
class HybridService implements NetworkStructureInterface
{
    public function slug(): string
    {
        return 'hybrid';
    }

    /**
     * Place a user in the Hybrid structure (idempotent).
     *
     * In a full implementation this would place the user in each sub-structure.
     * The skeleton is a no-op.
     */
    public function place(User $user, ?User $sponsor = null)
    {
        return null;
    }

    /**
     * The upline (ancestors) of a user via the referral chain.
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
                break;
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
     * Structure-specific volume bonuses (zero rates — skeleton).
     *
     * A full implementation would delegate to the configured sub-structures
     * and merge their bonus outputs.
     */
    public function volumeBonuses(User $buyer, float|string $amount): Collection
    {
        return collect();
    }
}