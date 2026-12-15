<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * OI-16 + OI-17 — normalize monetary precision and correct stale `rewards` comments.
 *
 * OI-16 (ROADMAP 4.5 / DB-1): `payout_ledger.amount` was decimal(14,2) while
 *        `rewards.amount` and `vendor_earnings.*` use decimal(15,2). Align the
 *        ledger to (15,2) so every money column shares one precision — no real
 *        IRR overflow, but the columns were inconsistent.
 *
 * OI-17 (ROADMAP 4.5 / DB-2, DB-3): `rewards.type` and `rewards.status` carried
 *        inline comments that no longer match what the engine writes — the engine
 *        writes one of the 21 `RewardEngineService::REWARD_TYPES` values and the
 *        status `completed`. Correct the source-of-truth comments. (Column
 *        comments are a no-op on SQLite, which does not persist them, so the
 *        authoritative description also lives in docs/DATABASE.md.)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payout_ledger', function (Blueprint $table) {
            $table->decimal('amount', 15, 2)->change();
        });

        Schema::table('rewards', function (Blueprint $table) {
            $table->string('type')->default('order')->comment(
                'One of RewardEngineService::REWARD_TYPES (pair_bonus, balance_bonus, rank_bonus, …)'
            )->change();
            $table->string('status')->default('pending')->comment(
                'pending | completed (ProcessReward writes `completed`)'
            )->change();
        });
    }

    public function down(): void
    {
        Schema::table('rewards', function (Blueprint $table) {
            $table->string('type')->default('order')->comment('order, referral, bonus')->change();
            $table->string('status')->default('pending')->comment('pending, credited, used')->change();
        });

        Schema::table('payout_ledger', function (Blueprint $table) {
            $table->decimal('amount', 14, 2)->change();
        });
    }
};