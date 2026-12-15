<?php

namespace Tests\Feature;

use App\Exceptions\InsufficientFundsException;
use App\Models\AuditLog;
use App\Models\PayoutLedger;
use App\Models\User;
use App\Services\TransferService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\EcommerceSeeder;
use Tests\TestCase;

/**
 * OI-11 (Phase 11) — audit trail for financial events.
 *
 *  - wallet transfer   → 'transfer.completed' (atomic, inside the transaction)
 *  - transfer replay   → 'transfer.replayed'  (the attempt is security-relevant)
 *  - failed transfer   → NO audit rows at all
 *  - rate create       → 'rate.created'   (actor + new values)
 *  - rate update       → 'rate.updated'   (old + new values)
 *  - rate deactivate   → 'rate.deactivated' (pre-deletion snapshot)
 */
class AuditLogFinancialTest extends TestCase
{
    use EcommerceSeeder;
    use RefreshDatabase;

    private function makeUser(float $balance = 0.0): User
    {
        return User::factory()->create([
            'email' => 'af-'.uniqid().'@example.com',
            'balance' => $balance,
        ]);
    }

    // ── transfers ─────────────────────────────────────────────────────────────

    public function test_transfer_completed_logs_audit_entry(): void
    {
        $from = $this->makeUser(100.00);
        $to = $this->makeUser(0.00);

        $debit = app(TransferService::class)->transfer($from, $to, '30.00', 'audit-ref');

        $entry = AuditLog::where('action', 'transfer.completed')->first();
        $this->assertNotNull($entry);
        $this->assertSame($from->id, $entry->user_id);
        $this->assertSame($debit->id, $entry->subject_id);
        $this->assertSame((new PayoutLedger)->getMorphClass(), $entry->subject_type);
        $this->assertSame('30.00', $entry->new_values['amount']);
        $this->assertSame($to->id, $entry->new_values['recipient_id']);
        $this->assertSame('audit-ref', $entry->new_values['reference']);
    }

    public function test_transfer_replay_logs_replayed_event_not_duplicate_completed(): void
    {
        $from = $this->makeUser(100.00);
        $to = $this->makeUser(0.00);
        $service = app(TransferService::class);

        $service->transfer($from, $to, '20.00', 'dup-audit-ref');
        // Replay: same from/to/amount/reference → same idempotency key.
        $service->transfer($from->fresh(), $to->fresh(), '20.00', 'dup-audit-ref');

        $this->assertSame(1, AuditLog::where('action', 'transfer.completed')->count());
        $this->assertSame(1, AuditLog::where('action', 'transfer.replayed')->count());

        $replayed = AuditLog::where('action', 'transfer.replayed')->first();
        $this->assertSame($from->id, $replayed->user_id);
        $this->assertSame('20.00', $replayed->new_values['amount']);
    }

    public function test_failed_transfer_leaves_no_transfer_audit_rows(): void
    {
        $from = $this->makeUser(10.00);
        $to = $this->makeUser(0.00);

        try {
            app(TransferService::class)->transfer($from, $to, '50.00', 'fail-ref');
            $this->fail('Expected InsufficientFundsException');
        } catch (InsufficientFundsException) {
            // expected
        }

        $this->assertSame(0, AuditLog::where('action', 'like', 'transfer.%')->count());
        $this->assertSame(10.00, (float) $from->fresh()->balance);
    }

    // ── rate versions ────────────────────────────────────────────────────────

    public function test_rate_creation_logs_audit_entry_with_actor(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)
            ->postJson('/admin/rates', [
                'version' => 'v-audit-1',
                'effective_from' => now()->toDateTimeString(),
                'rates' => ['sponsor_bonus' => '5.00'],
            ])
            ->assertStatus(201)
            ->assertJsonPath('success', true);

        $entry = AuditLog::where('action', 'rate.created')->first();
        $this->assertNotNull($entry);
        $this->assertSame($admin->id, $entry->user_id);
        $this->assertSame('v-audit-1', $entry->new_values['version']);
        $this->assertSame(['sponsor_bonus' => '5.00'], $entry->new_values['rates']);
    }

    public function test_rate_update_logs_old_and_new_values(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)
            ->postJson('/admin/rates', [
                'version' => 'v-audit-2',
                'effective_from' => now()->subDays(5)->toDateTimeString(),
                'rates' => ['sponsor_bonus' => '5.00'],
            ])
            ->assertStatus(201);

        $newDate = now()->startOfDay()->toDateTimeString();
        $this->actingAs($admin)
            ->patchJson('/admin/rates/v-audit-2', ['effective_from' => $newDate])
            ->assertStatus(200)
            ->assertJsonPath('success', true);

        $entry = AuditLog::where('action', 'rate.updated')->first();
        $this->assertNotNull($entry);
        $this->assertSame($admin->id, $entry->user_id);
        $this->assertNotSame($entry->old_values['effective_from'], $newDate);
        $this->assertSame($newDate, $entry->new_values['effective_from']);
    }

    public function test_rate_deactivation_logs_audit_entry(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)
            ->postJson('/admin/rates', [
                'version' => 'v-audit-3',
                'effective_from' => now()->toDateTimeString(),
                'rates' => ['sponsor_bonus' => '5.00'],
            ])
            ->assertStatus(201);

        $this->actingAs($admin)
            ->deleteJson('/admin/rates/v-audit-3')
            ->assertStatus(200)
            ->assertJsonPath('success', true);

        $entry = AuditLog::where('action', 'rate.deactivated')->first();
        $this->assertNotNull($entry);
        $this->assertSame($admin->id, $entry->user_id);
        $this->assertSame('v-audit-3', $entry->old_values['version']);
        $this->assertSame(['sponsor_bonus' => '5.00'], $entry->old_values['rates']);
    }
}