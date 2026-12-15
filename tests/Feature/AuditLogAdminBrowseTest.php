<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\EcommerceSeeder;
use Tests\TestCase;

/**
 * OI-11 (Phase 11) — admin browsing of the append-only audit trail.
 *
 *  - guest                → redirect to login
 *  - non-admin            → 403
 *  - admin                → 200 with a paginated, filtered listing
 *  - filters              → action (partial), user_id, subject_type + subject_id,
 *                           from/to (date range), per_page (pagination)
 */
class AuditLogAdminBrowseTest extends TestCase
{
    use EcommerceSeeder;
    use RefreshDatabase;

    private function makeUser(string $prefix = 'browse'): User
    {
        return User::factory()->create([
            'email' => $prefix.'-'.uniqid().'@example.com',
        ]);
    }

    // ── access control ───────────────────────────────────────────────────────

    public function test_guest_cannot_browse_audit_logs(): void
    {
        $this->get('/admin/audit-logs')->assertRedirect(route('login'));
    }

    public function test_non_admin_cannot_browse_audit_logs(): void
    {
        $customer = $this->makeCustomer();

        $this->actingAs($customer)
            ->getJson('/admin/audit-logs')
            ->assertForbidden();
    }

    // ── listing ──────────────────────────────────────────────────────────────

    public function test_admin_can_browse_audit_logs(): void
    {
        $admin = $this->makeAdmin();
        $this->makeUser('member');

        $response = $this->actingAs($admin)->getJson('/admin/audit-logs');

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'success',
                'data' => ['data', 'total', 'per_page', 'current_page', 'last_page'],
            ]);

        $actions = array_column($response->json('data.data'), 'action');
        $this->assertContains('user.created', $actions, 'the member-creation audit row must be listed');
    }

    // ── filters ──────────────────────────────────────────────────────────────

    public function test_admin_can_filter_by_action(): void
    {
        $admin = $this->makeAdmin();
        $this->makeUser('noise');

        AuditLog::log(action: 'rate.updated', user: $admin, oldValues: ['x' => 1], newValues: ['x' => 2]);

        $rows = $this->actingAs($admin)
            ->getJson('/admin/audit-logs?action=rate')
            ->assertStatus(200)
            ->json('data.data');

        $this->assertNotEmpty($rows);
        foreach ($rows as $row) {
            $this->assertStringContainsString('rate', $row['action']);
        }
        $this->assertNotContains('user.created', array_column($rows, 'action'));
    }

    public function test_admin_can_filter_by_actor_user_id(): void
    {
        $admin = $this->makeAdmin();
        $other = $this->makeUser('actor');

        AuditLog::log(action: 'system.maintenance', user: $other);

        $rows = $this->actingAs($admin)
            ->getJson('/admin/audit-logs?user_id='.$other->id)
            ->assertStatus(200)
            ->json('data.data');

        $this->assertNotEmpty($rows);
        foreach ($rows as $row) {
            $this->assertSame($other->id, $row['user_id']);
        }
    }

    public function test_admin_can_filter_by_subject(): void
    {
        $admin = $this->makeAdmin();
        $target = $this->makeUser('subject');

        AuditLog::log(action: 'user.suspended', user: $admin, subject: $target);

        $morph = (new User)->getMorphClass();
        $rows = $this->actingAs($admin)
            ->getJson('/admin/audit-logs?subject_type='.$morph.'&subject_id='.$target->id)
            ->assertStatus(200)
            ->json('data.data');

        $this->assertNotEmpty($rows);
        $this->assertContains('user.suspended', array_column($rows, 'action'));
        foreach ($rows as $row) {
            $this->assertSame($target->id, $row['subject_id']);
        }
    }

    public function test_admin_can_filter_by_date_range(): void
    {
        $admin = $this->makeAdmin();

        AuditLog::log(action: 'audit.old', user: $admin);
        AuditLog::log(action: 'audit.new', user: $admin);

        // Backdate one entry directly (query builder — intentionally bypasses
        // the append-only model hooks, which only guard the business path).
        $old = AuditLog::where('action', 'audit.old')->first();
        DB::table('audit_logs')->where('id', $old->id)->update([
            'created_at' => now()->subDays(2),
        ]);

        $rows = $this->actingAs($admin)
            ->getJson('/admin/audit-logs?from='.now()->subDay()->format('Y-m-d'))
            ->assertStatus(200)
            ->json('data.data');

        $actions = array_column($rows, 'action');
        $this->assertContains('audit.new', $actions);
        $this->assertNotContains('audit.old', $actions);
    }

    public function test_invalid_filter_input_is_rejected(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)
            ->getJson('/admin/audit-logs?from=not-a-date')
            ->assertStatus(422);

        $this->actingAs($admin)
            ->getJson('/admin/audit-logs?per_page=9999')
            ->assertStatus(422);
    }

    // ── pagination ───────────────────────────────────────────────────────────

    public function test_admin_can_paginate_audit_logs(): void
    {
        $admin = $this->makeAdmin();

        for ($i = 1; $i <= 30; $i++) {
            AuditLog::log(action: 'batch.event.'.$i, user: $admin);
        }

        $data = $this->actingAs($admin)
            ->getJson('/admin/audit-logs?per_page=10&page=2')
            ->assertStatus(200)
            ->json('data');

        $this->assertCount(10, $data['data']);
        $this->assertSame(2, $data['current_page']);
        $this->assertSame(10, $data['per_page']);
        $this->assertGreaterThanOrEqual(30, $data['total']);
        $this->assertSame((int) ceil($data['total'] / 10), (int) $data['last_page']);
    }
}