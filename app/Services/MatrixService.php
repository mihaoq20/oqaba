<?php

namespace App\Services;

use App\Contracts\NetworkStructureInterface;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * OI-5 — Matrix structure (skeleton, zero rates).
 *
 * The Matrix structure places users into a fixed-width grid (e.g. 2×5, 3×6).
 * Commissions flow from a user's "source" cell to all cells in a fixed
 * width×depth rectangle below them.
 *
 * This implementation is a SKELETON with zero rates — it is registered in
 * the `network_structures` registry and can be activated via settings, but
 * all bonus calculations return zero until the owner approves rates (§13.1)
 * and the full Matrix engine is built out.
 *
 * The upline walk reuses the `referrals` table (single referrer chain).
 */
class MatrixService implements NetworkStructureInterface
{
    /**
     * Default matrix depth (rows below the source).
     */
    public const DEFAULT_DEPTH = 5;

    public function slug(): string
    {
        return 'matrix';
    }

    /**
     * Place a user in the Matrix structure (idempotent).
     *
     * In a full implementation this would assign a cell position. The
     * skeleton is a no-op — the existing `referrals` table already tracks
     * the sponsor relationship.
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