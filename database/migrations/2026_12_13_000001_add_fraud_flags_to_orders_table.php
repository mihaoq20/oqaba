<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * OI-2 — anti-fraud flags on orders.
 *
 * The reward engine (RewardEngineService) runs a FraudCheckService before
 * crediting any payout. When a self-cash-out pattern is detected (self-purchase,
 * or buying stock of a fraud-dependent upline) the order is flagged here and the
 * payout is suppressed. `fraud_reasons` stores human-readable reasons (en) so an
 * admin can review WHY the order was held (design note: docs/OI_DESIGN_NOTES.md).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            if (! Schema::hasColumn('orders', 'suspicious')) {
                $table->boolean('suspicious')->default(false)->after('refunded_amount');
            }
            if (! Schema::hasColumn('orders', 'fraud_reasons')) {
                $table->json('fraud_reasons')->nullable()->after('suspicious');
            }
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['suspicious', 'fraud_reasons']);
        });
    }
};