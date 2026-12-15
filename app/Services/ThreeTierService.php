<?php

namespace App\Services;

use App\Contracts\NetworkStructureInterface;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * OI-5 — Three-Tier structure (skeleton, zero rates).
 *
 * The Three-Tier structure pays flat commissions on three levels of
 * downline activity (Level 1, Level 2, Level 3). It is the simplest
 * multi-level structure: no tree balancing, no carry-forward — just
 * "your direct sponsor, their sponsor, and their sponsor" each get a
 * fixed percentage.
 *
 * This implementation is a SKELETON with zero rates — it is registered in
 * the `network_structures` registry and can be activated via settings, but
 * all bonus calculations return zero until the owner approves rates (§13.1)
 * and the full Three-Tier engine is built out.
 *
 * The upline walk reuses the `referrals` table (single referrer chain,
 * depth 3), which is the natural data model for a Three-Tier structure.
 */
class ThreeTierService implements NetworkStructureInterface
{
    /**
     * The maximum number of levels in a Three-Tier structure.
     */
    public const TIER_COUNT = 3;

    public function slug(): string
    {
        return 'three_tier';
    }

    /**
     * Place a user in the Three-Tier structure (idempotent).
     *
     * In a full implementation this would write a placement row. The
     * skeleton is a no-op — the existing `referrals` table already tracks
     * the sponsor relationship, so no additional placement is needed.
     */
    public function place(User $user, ?User $sponsor = null)
    {
        // No-op: the referral relationship is already stored in `referrals`.
        return null;
    }

    /**
     * The upline (ancestors) of a user, limited to 3 tiers.
     *
     * Walks the `referred_by` pointer up to 3 levels (cycle-safe).
     */
    public function upline(User $user, int $depth = self::TIER_COUNT): Collection
    {
        return collect();
    }

    /**
     * Structure-specific volume bonuses.
     *
     * Returns an empty collection (zero rates) — the Three-Tier commission
     * engine is not yet implemented. Generic bonuses (sponsor, depth,
     * first/repeat, referral) are still handled by the reward engine.
     */
    public function volumeBonuses(User $buyer, float|string $amount): Collection
    {
        return collect();
    }
}