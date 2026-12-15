<?php

namespace App\Contracts;

use App\Models\User;
use Illuminate\Support\Collection;

/**
 * OI-5 — contract every network-structure service must satisfy (§12).
 *
 * The 10 supported structures (Binary, Unilevel, Matrix, X-Plan, Genealogy,
 * Three-Tier, Hybrid, Double Binary, Cyclical, Star) are registered in the
 * `network_structures` table. Only one is active at a time (default: binary).
 *
 * A structure being "active" does NOT mean actual payouts are permitted —
 * that is governed by the rate settings and the reward engine's caps (§13.1,
 * §23-18/19). The structure service is responsible for:
 *  - placing a user in the structure (idempotent),
 *  - propagating volume and computing structure-specific bonuses,
 *  - resolving the upline (ancestors) for generic bonus calculations.
 */
interface NetworkStructureInterface
{
    /**
     * The unique slug identifying this structure (e.g. 'binary', 'unilevel').
     */
    public function slug(): string;

    /**
     * Place a user in the structure under their sponsor (idempotent).
     *
     * Replacing an existing placement is a no-op; creating a new one is
     * idempotent (calling twice yields the same result). Implementations
     * may return the placement record for internal use.
     */
    public function place(User $user, ?User $sponsor = null);

    /**
     * The upline (ancestors) of a user, nearest first, up to $depth levels.
     *
     * @return Collection<int, User>
     */
    public function upline(User $user, int $depth = 7): Collection;

    /**
     * Process an order's volume through this structure and return the
     * structure-specific bonus entries (pair, balance, matrix cell, tier, …).
     *
     * Implementations with zero rates (Unilevel, Three-Tier skeletons) return
     * an empty collection — the generic bonuses (sponsor, depth, first/repeat,
     * referral) are handled separately by the reward engine.
     *
     * @param  float|string  $amount  The order's final amount (exact decimal).
     * @return Collection<int, array{user_id: int, amount: string, type: string, description: string}>
     */
    public function volumeBonuses(User $buyer, float|string $amount): Collection;
}