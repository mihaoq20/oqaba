<?php

namespace App\Services;

use App\Contracts\NetworkStructureInterface;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * OI-5 — Cyclical (Checkered) structure (skeleton, zero rates).
 *
 * The Cyclical structure is rank-up based: users cycle through positions
 * in a checkered grid, and commissions are earned based on rank progression.
 *
 * This implementation is a SKELETON with zero rates — it is registered in
 * the `network_structures` registry and can be activated via settings, but
 * all bonus calculations return zero until the owner approves rates (§13.1)
 * and the full Cyclical engine is built out.
 *
 * The upline walk reuses the `referrals` table (single referrer chain).
 */
class CyclicalService implements NetworkStructureInterface
{
    /**
     * Default Cyclical upline depth.
     */
    public const DEFAULT_DEPTH = 7;

    public function slug(): string
    {
        return 'cyclical';
    }

    /**
     * Place a user in the Cyclical structure (idempotent).
     *
     * In a full implementation this would assign a checkered-grid position.
     * The skeleton is a no-op.
     */
    public function place(User $user, ?User $sponsor = null)
    {
        return null;
    }

    /**
     * The upline (ancestors) of a user via the referral chain.
     */
    public function upline(User $user, int $depth = self::DEFAULT_DEPTH): Collection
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
     */
    public function volumeBonuses(User $buyer, float|string $amount): Collection
    {
        return collect();
    }
}