<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Financial safety requirements (master prompt §17):
 * هر عملیات مالی باید دارای شناسه یکتا، منبع، زمان، مبلغ، ارز، وضعیت،
 * نسخه قانون مالی، کلید idempotency و audit باشد.
 *
 * - idempotency_key : prevents duplicate crediting (webhook replay / job retry)
 * - source          : origin of the entry (order_paid, referral, refund, system)
 * - rule_version    : version of the financial rule set used for the calculation
 * - currency        : ISO currency code
 * - reversal_of     : audit link to the original entry for reversal events (§14 rule 12)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payout_ledger', function (Blueprint $table) {
            $table->string('idempotency_key', 64)->nullable()->after('status');
            $table->string('source', 32)->default('system')->after('idempotency_key');
            $table->string('rule_version', 32)->nullable()->after('source');
            $table->string('currency', 12)->default('IRR')->after('rule_version');
            $table->unsignedBigInteger('reversal_of')->nullable()->after('currency');
        });

        Schema::table('payout_ledger', function (Blueprint $table) {
            $table->unique('idempotency_key', 'payout_ledger_idempotency_key_unique');
            $table->foreign('reversal_of')->references('id')->on('payout_ledger')->nullOnDelete();
            $table->index(['order_id', 'reward_type']);
        });

        // Cumulative refunded amount for accurate partial-refund accounting (§14 rule 8).
        Schema::table('orders', function (Blueprint $table) {
            if (! Schema::hasColumn('orders', 'refunded_amount')) {
                $table->decimal('refunded_amount', 15, 2)->default(0)->after('final_amount');
            }
        });

        // A reward can be credited only once per (user, order, type) — replay guard (§14 rule 13).
        Schema::table('rewards', function (Blueprint $table) {
            if (! Schema::hasIndex('rewards', 'rewards_user_order_type_unique')) {
                $table->unique(['user_id', 'order_id', 'type'], 'rewards_user_order_type_unique');
            }
        });
    }

    public function down(): void
    {
        Schema::table('payout_ledger', function (Blueprint $table) {
            $table->dropForeign(['reversal_of']);
            $table->dropUnique('payout_ledger_idempotency_key_unique');
            $table->dropIndex(['order_id', 'reward_type']);
        });

        Schema::table('payout_ledger', function (Blueprint $table) {
            $table->dropColumn(['idempotency_key', 'source', 'rule_version', 'currency', 'reversal_of']);
        });
    }
};