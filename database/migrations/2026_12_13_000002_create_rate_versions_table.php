<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * OI-3 — versioned reward rates with effective dates.
 *
 * Replaces the flat `settings` key/value rates with an auditable, effective-date
 * version. Exactly one version is active at a time (managed transactionally by
 * RateResolverService); the engine resolves rates from the active version first
 * and falls back to the legacy `settings` map when none is active. Every ledger
 * credit is stamped with the active `version` via `rule_version` (design note:
 * docs/OI_DESIGN_NOTES.md).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rate_versions', function (Blueprint $table) {
            $table->id();
            $table->string('version', 32);
            $table->dateTime('effective_from');
            $table->json('rates');
            $table->boolean('is_active')->default(false);
            $table->timestamps();

            $table->index(['is_active', 'effective_from']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rate_versions');
    }
};