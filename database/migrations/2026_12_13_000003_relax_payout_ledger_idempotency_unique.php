<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * OI-7 — Relax payout_ledger.idempotency_key to a composite unique.
 *
 * A user-to-user transfer is a single logical event that produces TWO ledger
 * legs (debit + credit) which, by design, share the SAME idempotency-derived
 * key (see App\Services\TransferService::transfer). The previous single-column
 * unique index (`payout_ledger_idempotency_key_unique`) made that impossible —
 * inserting the second leg would violate the constraint and roll the whole
 * transfer back.
 *
 * The idempotency guarantee is preserved (and stays race-safe, as it was) by
 * making the key unique PER reward_type: one idempotency event may carry at
 * most one row of a given reward_type, but a transfer pair legitimately
 * carries two (transfer_out + transfer_in). Single-leg credits (e.g.
 * ProcessReward, where the key already encodes the reward_type) still collapse
 * to "one row per key", so their replay/no-op semantics are unchanged.
 *
 * Idempotency is also enforced at the application layer (each service checks
 * for an existing row before inserting inside a locked transaction).
 */
return new class extends Migration
{
    private const OLD_UNIQUE = 'payout_ledger_idempotency_key_unique';

    private const NEW_UNIQUE = 'payout_ledger_idempotency_reward_unique';

    public function up(): void
    {
        Schema::table('payout_ledger', function (Blueprint $table) {
            if (Schema::hasIndex('payout_ledger', self::OLD_UNIQUE)) {
                $table->dropUnique(self::OLD_UNIQUE);
            }
        });

        Schema::table('payout_ledger', function (Blueprint $table) {
            if (! Schema::hasIndex('payout_ledger', self::NEW_UNIQUE)) {
                $table->unique(['idempotency_key', 'reward_type'], self::NEW_UNIQUE);
            }
        });
    }

    public function down(): void
    {
        Schema::table('payout_ledger', function (Blueprint $table) {
            if (Schema::hasIndex('payout_ledger', self::NEW_UNIQUE)) {
                $table->dropUnique(self::NEW_UNIQUE);
            }
        });

        Schema::table('payout_ledger', function (Blueprint $table) {
            if (! Schema::hasIndex('payout_ledger', self::OLD_UNIQUE)) {
                $table->unique('idempotency_key', self::OLD_UNIQUE);
            }
        });
    }
};