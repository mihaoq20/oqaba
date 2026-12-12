<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('referrals', function (Blueprint $table) {
            $table->timestamp('completed_at')->nullable()->after('status');
            $table->index(['referrer_id', 'referred_id'], 'referrals_referrer_referred_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('referrals', function (Blueprint $table) {
            $table->dropIndex('referrals_referrer_referred_unique');
            $table->dropColumn('completed_at');
        });
    }
};