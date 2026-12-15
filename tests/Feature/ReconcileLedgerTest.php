<?php

namespace Tests\Feature;

use App\Models\PayoutLedger;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\Support\EcommerceSeeder;
use Tests\TestCase;

/**
 * OI-4 / §۲۳-۲۲ — reconcile:ledger
 *
 * Guarantees the cache `users.balance` can always be rebuilt from the
 * append-only source of truth `payout_ledger` (decision D12). The command
 * must report drift, fix it idempotently, and expose machine-readable output
 * so an external cron can alert on mismatches.
 */
class ReconcileLedgerTest extends TestCase
{
    use EcommerceSeeder;
    use RefreshDatabase;

    private function credit(User $user, string $amount, int $reversalOf = 0): int
    {
        $row = PayoutLedger::create([
            'user_id' => $user->id,
            'order_id' => null,
            'reward_type' => 'pair',
            'amount' => $amount,
            'status' => 'completed',
            'description' => 'credit',
            'processed_at' => now(),
            'idempotency_key' => 'rec-'.uniqid(),
            'source' => 'order_paid',
            'rule_version' => '1.0.0',
            'currency' => 'IRR',
            'reversal_of' => $reversalOf ?: null,
        ]);
        return $row->id;
    }

    /**
     * A clean user: balance equals the ledger sum. Report only — no change.
     */
    public function test_clean_balance_matches_ledger(): void
    {
        $user = $this->makeCustomer();
        $this->credit($user, '1500.00');
        $user->forceFill(['balance' => '1500.00'])->save();

        $this->assertSame(0, Artisan::call('reconcile:ledger', ['--json' => true]));

        $out = json_decode(trim(Artisan::output()), true);
        $this->assertIsArray($out);
        $this->assertSame(1, $out['checked_users']);
        $this->assertSame(0, $out['discrepancies']);
        $this->assertSame(0, $out['fixed']);
    }

    /**
     * Report mode must not touch the DB — drift is only surfaced, never fixed
     * implicitly. Running --fix then must restore the balance and be
     * idempotent (a second --fix is a no-op).
     */
    public function test_report_only_does_not_change_balance_and_fix_is_idempotent(): void
    {
        $user = $this->makeCustomer();
        $this->credit($user, '1000.00');

        // Deliberately wrong cache value: balance drifted from the ledger.
        $user->forceFill(['balance' => '424.24'])->save();

        // Report-only (default): detects drift, changes nothing.
        $this->assertSame(1, Artisan::call('reconcile:ledger'));
        $this->assertSame(424.24, (float) $user->fresh()->balance);

        // First --fix: rebuilds from ledger.
        $this->assertSame(1, Artisan::call('reconcile:ledger', ['--fix' => true]));
        $this->assertSame(1000.00, (float) $user->fresh()->balance);

        // Second --fix: idempotent, no-op, exit 0 (no discrepancies remain).
        $this->assertSame(0, Artisan::call('reconcile:ledger', ['--fix' => true]));
        $this->assertSame(1000.00, (float) $user->fresh()->balance);
    }

    /**
     * A negative ledger sum (credit + reversal) must still be a valid
     * balance. The cache can drift to zero while the ledger says −300; the
     * command must detect and fix in that direction too.
     */
    public function test_negative_ledger_balance_is_detected_and_fixed(): void
    {
        $user = $this->makeCustomer();
        $credit = $this->credit($user, '500.00');
        $this->credit($user, '-800.00');
        // Ledger sum = −300.00.  Cache drifts to 0.
        $user->forceFill(['balance' => '0.00'])->save();

        $this->assertSame(1, Artisan::call('reconcile:ledger', ['--user' => (string) $user->id, '--fix' => true]));
        $this->assertSame(-300.00, (float) $user->fresh()->balance);
    }

    /**
     * --user must isolate scope: a drifted user that isn't the target is
     * left untouched.
     */
    public function test_user_scope_ignores_other_drifted_users(): void
    {
        $target = $this->makeCustomer();
        $other  = $this->makeCustomer();
        $this->credit($target, '500.00');
        $this->credit($other,  '500.00');
        $target->forceFill(['balance' => '99.99'])->save();
        $other->forceFill(['balance' => '1.00'])->save();

        // Fix only the target.
        $this->assertSame(1, Artisan::call('reconcile:ledger', ['--user' => (string) $target->id, '--fix' => true]));
        $this->assertSame(500.00, (float) $target->fresh()->balance);
        $this->assertSame(1.00,   (float) $other->fresh()->balance); // untouched
    }

    /**
     * JSON contract: the machine-readable payload carries checked_users,
     * discrepancies, fixed and the per-user entries with actual/expected
     * balances and the delta.
     */
    public function test_json_output_contains_full_reconciliation_report(): void
    {
        $user = $this->makeCustomer();
        $this->credit($user, '1000.00');
        $user->forceFill(['balance' => '100.00'])->save();

        $this->assertSame(1, Artisan::call('reconcile:ledger', ['--json' => true]));

        $out = json_decode(trim(Artisan::output()), true);
        $this->assertIsArray($out);
        $this->assertSame(1, $out['checked_users']);
        $this->assertSame(1, $out['discrepancies']);
        $this->assertSame(0, $out['fixed']);
        $this->assertCount(1, $out['users']);
        $this->assertSame('100.00', $out['users'][0]['actual_balance']);
        $this->assertSame('1000.00', $out['users'][0]['expected_balance']);
        $this->assertSame('-900.00', $out['users'][0]['delta']);
        $this->assertTrue($out['users'][0]['discrepancy']);
    }

    /**
     * Empty DB: no users at all — the command must succeed quietly.
     */
    public function test_empty_db_reports_zero_and_succeeds(): void
    {
        $this->assertSame(0, Artisan::call('reconcile:ledger'));
    }

    /**
     * Tolerance: a deviation of exactly 0.01 sits at the default tolerance
     * boundary (within → not flagged), but is flagged at a tighter tolerance.
     */
    public function test_tolerance_controls_discrepancy_detection(): void
    {
        $user = $this->makeCustomer();
        $this->credit($user, '1000.00');
        $user->forceFill(['balance' => '1000.01'])->save(); // 0.01 off

        // Default tolerance 0.01 → within tolerance → success.
        $this->assertSame(0, Artisan::call('reconcile:ledger'));
        // A tighter tolerance → flagged.
        $this->assertSame(1, Artisan::call('reconcile:ledger', ['--tolerance' => '0.009']));
    }
}