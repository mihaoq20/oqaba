<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Audit log — append-only audit trail of sensitive user state changes.
 *
 *  - user creation  → 'user.created'  (audit entry with new_values snapshot)
 *  - user update    → 'user.updated'  (only for sensitive fields; old/new values)
 *  - user deletion  → 'user.deleted'  (audit entry with old_values snapshot)
 *  - non-sensitive update (password)  → NO audit entry
 *  - AuditLog is append-only (update/delete throws RuntimeException)
 *  - request context (IP + user-agent) is captured
 */
class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    // ── created ──────────────────────────────────────────────────────────────

    public function test_user_creation_logs_audit_entry(): void
    {
        $user = User::factory()->create([
            'name'  => 'Test User',
            'email' => 'test@example.com',
            'phone' => '+989123456789',
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'action'       => 'user.created',
            'subject_type' => (new User)->getMorphClass(),
            'subject_id'   => $user->id,
        ]);

        $entry = AuditLog::where('action', 'user.created')->first();
        $this->assertSame('Test User', $entry->new_values['name']);
        $this->assertSame('test@example.com', $entry->new_values['email']);
        $this->assertNull($entry->old_values);
    }

    public function test_user_creation_by_admin_records_actor(): void
    {
        $admin = User::factory()->create(['name' => 'Admin', 'email' => 'admin@example.com']);

        $this->actingAs($admin);
        User::factory()->create([
            'name'  => 'New Member',
            'email' => 'member@example.com',
        ]);

        $entry = AuditLog::where('action', 'user.created')
            ->where('subject_id', '!=', $admin->id)
            ->first();

        $this->assertNotNull($entry);
        $this->assertSame($admin->id, $entry->user_id);
    }

    // ── updated ──────────────────────────────────────────────────────────────

    public function test_user_update_logs_audit_entry_with_changed_fields(): void
    {
        $user = User::factory()->create([
            'name'  => 'Before',
            'email' => 'before@example.com',
        ]);

        $user->update([
            'name'  => 'After',
            'email' => 'after@example.com',
        ]);

        $entry = AuditLog::where('action', 'user.updated')->first();
        $this->assertNotNull($entry);
        $this->assertSame($user->id, $entry->subject_id);
        $this->assertSame('Before', $entry->old_values['name']);
        $this->assertSame('before@example.com', $entry->old_values['email']);
        $this->assertSame('After', $entry->new_values['name']);
        $this->assertSame('after@example.com', $entry->new_values['email']);
    }

    public function test_user_update_non_sensitive_field_does_not_log(): void
    {
        $user = User::factory()->create();
        $user->update(['password' => 'brand-new-password']);

        $this->assertDatabaseCount('audit_logs', 1); // only 'user.created'
        $this->assertDatabaseMissing('audit_logs', ['action' => 'user.updated']);
    }

    public function test_user_role_change_is_logged(): void
    {
        $roleA = \App\Models\Role::create(['name' => 'role_a', 'description' => null]);
        $roleB = \App\Models\Role::create(['name' => 'role_b', 'description' => null]);

        $user = User::factory()->create(['role_id' => $roleA->id]);
        $user->update(['role_id' => $roleB->id]);

        $entry = AuditLog::where('action', 'user.updated')
            ->where('subject_id', $user->id)
            ->first();

        $this->assertNotNull($entry);
        $this->assertSame($roleA->id, $entry->old_values['role_id']);
        $this->assertSame($roleB->id, $entry->new_values['role_id']);
    }

    // ── deleted ──────────────────────────────────────────────────────────────

    public function test_user_deletion_logs_audit_entry_with_snapshot(): void
    {
        $user = User::factory()->create([
            'name'  => 'Doomed',
            'email' => 'doomed@example.com',
            'phone' => '+989999999999',
        ]);

        $user->delete();

        $entry = AuditLog::where('action', 'user.deleted')->first();
        $this->assertNotNull($entry);
        $this->assertSame($user->id, $entry->subject_id);
        $this->assertSame('Doomed', $entry->old_values['name']);
        $this->assertSame('doomed@example.com', $entry->old_values['email']);
        $this->assertNull($entry->new_values);
    }

    // ── append-only invariant ────────────────────────────────────────────────

    public function test_audit_log_is_append_only_cannot_update(): void
    {
        $user = User::factory()->create();
        $entry = AuditLog::where('action', 'user.created')->first();
        $this->assertNotNull($entry);

        $this->expectException(\RuntimeException::class);
        $entry->update(['action' => 'hacked']);
    }

    public function test_audit_log_is_append_only_cannot_delete(): void
    {
        $user = User::factory()->create();
        $entry = AuditLog::where('action', 'user.created')->first();
        $this->assertNotNull($entry);

        $this->expectException(\RuntimeException::class);
        $entry->delete();
    }

    // ── request context ──────────────────────────────────────────────────────

    public function test_audit_log_captures_ip_and_user_agent(): void
    {
        $user = User::factory()->create(['name' => 'Before']);

        $request = \Illuminate\Http\Request::create('/audit-test', 'POST');
        $request->server->set('REMOTE_ADDR', '10.0.0.42');
        $request->headers->set('User-Agent', 'AuditLogTest/1.0');
        app()->instance('request', $request);

        $user->update(['name' => 'After']);

        $entry = AuditLog::where('action', 'user.updated')->first();
        $this->assertNotNull($entry);
        $this->assertSame('10.0.0.42', $entry->ip_address);
        $this->assertSame('AuditLogTest/1.0', $entry->user_agent);
    }

    // ── static helper ────────────────────────────────────────────────────────

    public function test_static_log_helper_writes_entry_directly(): void
    {
        $user = User::factory()->create();

        AuditLog::log(
            action: 'rate.updated',
            user: $user,
            oldValues: ['percent' => 0.05],
            newValues: ['percent' => 0.10],
        );

        $this->assertDatabaseHas('audit_logs', [
            'action'  => 'rate.updated',
            'user_id' => $user->id,
        ]);

        $entry = AuditLog::where('action', 'rate.updated')->first();
        $this->assertSame(0.05, $entry->old_values['percent']);
        $this->assertSame(0.10, $entry->new_values['percent']);
    }
}
