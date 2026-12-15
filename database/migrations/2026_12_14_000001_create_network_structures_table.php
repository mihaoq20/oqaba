<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * OI-5 — registry of the 10 network structures (§12).
 *
 * Each structure row carries an independent settings JSON (config) so that
 * membership criteria, upline depth, caps, carry-forward, ranks, etc. are
 * per-structure and runtime-configurable (master prompt §12: «هر طرح باید
 * تنظیمات مستقل داشته باشد»).
 *
 * Only ONE structure is `is_active` at a time. The resolver picks the active
 * one and delegates to the corresponding service. A structure being active
 * does NOT mean actual payouts are permitted — that is governed by the rate
 * settings and the reward engine's caps (§13.1, §23-18/19).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('network_structures', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique()->comment('binary, unilevel, matrix, xplan, genealogy, three_tier, hybrid, double_binary, cyclical, star');
            $table->string('name');
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(false)->index();
            $table->json('config')->nullable()->comment('independent settings: upline_depth, cap, carry_forward, ranks, …');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('network_structures');
    }
};