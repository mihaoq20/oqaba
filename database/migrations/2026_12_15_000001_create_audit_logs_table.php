<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * audit_logs — immutable audit trail of privileged / sensitive state changes.
 *
 * Every row records WHO (user_id), WHAT (action, subject), WHEN (created_at),
 * and the before/after snapshot (old_values / new_values as JSON).
 *
 * The table is append-only — mirroring the PayoutLedger pattern — enforced by
 * the model's booted() hooks (throw on update/delete).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();

            // Actor — the authenticated user who triggered the action.
            // Nullable for system-level events (seeds, console commands).
            $table->foreignId('user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            // Machine-readable action label, e.g. 'user.created', 'rate.updated'.
            $table->string('action', 80)->index();

            // Polymorphic subject (the entity that changed, if any).
            $table->string('subject_type')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->index(['subject_type', 'subject_id'], 'audit_logs_subject_index');

            // Before / after snapshot of the relevant attributes (JSON).
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();

            // Request context for forensic tracing.
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};