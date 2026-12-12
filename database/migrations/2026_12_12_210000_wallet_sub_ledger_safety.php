<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Wallet & ledger safety (master prompt §17 کیف پول و دفترکل):
 * هر عملیات مالی باید دارای شناسه یکتا، منبع، زمان، مبلغ، ارز، وضعیت،
 * نسخه قانون مالی و کلید idempotency و audit باشد.
 *
 * - withdrawal_requests.idempotency_key : double-submit / replay guard
 * - withdrawal_requests.rule_version    : financial rule version at request time
 * - withdrawal_requests.currency        : ISO currency code
 * - vendor_earnings.settled_amount      : partial settlement (settled portion of a pending row)
 * - vendor_earnings.rule_version        : rule version used when the earning was recorded
 * - vendor_earnings.currency            : ISO currency code
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('withdrawal_requests', function (Blueprint $table) {
            if (! Schema::hasColumn('withdrawal_requests', 'idempotency_key')) {
                $table->string('idempotency_key', 64)->nullable()->after('account_info');
            }
            if (! Schema::hasColumn('withdrawal_requests', 'rule_version')) {
                $table->string('rule_version', 32)->nullable()->after('idempotency_key');
            }
            if (! Schema::hasColumn('withdrawal_requests', 'currency')) {
                $table->string('currency', 12)->default('IRR')->after('rule_version');
            }
        });

        Schema::table('withdrawal_requests', function (Blueprint $table) {
            if (! Schema::hasIndex('withdrawal_requests', 'withdrawal_requests_idempotency_key_unique')) {
                $table->unique('idempotency_key', 'withdrawal_requests_idempotency_key_unique');
            }
        });

        Schema::table('vendor_earnings', function (Blueprint $table) {
            if (! Schema::hasColumn('vendor_earnings', 'settled_amount')) {
                $table->decimal('settled_amount', 15, 2)->default(0)->after('status');
            }
            if (! Schema::hasColumn('vendor_earnings', 'rule_version')) {
                $table->string('rule_version', 32)->nullable()->after('settled_amount');
            }
            if (! Schema::hasColumn('vendor_earnings', 'currency')) {
                $table->string('currency', 12)->default('IRR')->after('rule_version');
            }
        });
    }

    public function down(): void
    {
        Schema::table('withdrawal_requests', function (Blueprint $table) {
            $table->dropUnique('withdrawal_requests_idempotency_key_unique');
        });

        Schema::table('withdrawal_requests', function (Blueprint $table) {
            $table->dropColumn(['idempotency_key', 'rule_version', 'currency']);
        });

        Schema::table('vendor_earnings', function (Blueprint $table) {
            $table->dropColumn(['settled_amount', 'rule_version', 'currency']);
        });
    }
};
