<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->index('user_id');
            $table->index('status');
            $table->index(['status', 'created_at']);
        });

        Schema::table('products', function (Blueprint $table) {
            $table->index('category_id');
            $table->index('seller_id');
            $table->index(['is_active', 'created_at']);
        });

        Schema::table('payout_ledger', function (Blueprint $table) {
            $table->index('created_at');
        });

        Schema::table('vendor_earnings', function (Blueprint $table) {
            $table->index('created_at');
        });

        Schema::table('withdrawal_requests', function (Blueprint $table) {
            $table->index('created_at');
        });

        Schema::table('referrals', function (Blueprint $table) {
            $table->index('referred_id');
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['status', 'created_at']);
            $table->dropIndex('status');
            $table->dropIndex('user_id');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex(['is_active', 'created_at']);
            $table->dropIndex('seller_id');
            $table->dropIndex('category_id');
        });

        Schema::table('payout_ledger', function (Blueprint $table) {
            $table->dropIndex('created_at');
        });

        Schema::table('vendor_earnings', function (Blueprint $table) {
            $table->dropIndex('created_at');
        });

        Schema::table('withdrawal_requests', function (Blueprint $table) {
            $table->dropIndex('created_at');
        });

        Schema::table('referrals', function (Blueprint $table) {
            $table->dropIndex('status');
            $table->dropIndex('referred_id');
        });
    }
};
