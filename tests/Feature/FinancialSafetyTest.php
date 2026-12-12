<?php

namespace Tests\Feature;

use App\Jobs\ProcessReward;
use App\Models\PayoutLedger;
use App\Models\Reward;
use App\Models\Role;
use App\Models\User;
use App\Services\BinaryTreeService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

/**
 * Phase 1 — Financial-safety core (master prompt §14 rules 8 & 12, §23):
 * idempotent credits, append-only ledger, cycle-safe binary tree,
 * multi-role permission resolution.
 */
class FinancialSafetyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->make(BinaryTreeService::class)->place(
            User::factory()->create(['email' => 'root-'.uniqid().'@example.com'])
        );

        // Permission gate used by the multi-role tests.
        Route::middleware(['auth', 'role:admin'])->get('/__role_gate', fn () => 'ok');
    }

    private function makeUser(float $balance = 0.0): User
    {
        $user = User::factory()->create(['email' => 'user-'.uniqid().'@example.com']);
        $user->forceFill(['balance' => (string) $balance])->save();

        return $user;
    }

    private function makeOrder(User $user): \App\Models\Order
    {
        return \App\Models\Order::create([
            'order_number' => 'ORD-'.uniqid(),
            'user_id' => $user->id,
            'total_amount' => '100.00',
            'discount_amount' => '0.00',
            'final_amount' => '100.00',
            'refunded_amount' => '0.00',
            'status' => 'paid',
            'payment_method' => 'card',
            'payment_status' => 'paid',
        ]);
    }

    private function creditRow(array $attrs): array
    {
        return array_merge([
            'user_id' => $attrs['user_id'],
            'order_id' => null,
            'reward_type' => 'first_purchase_bonus',
            'amount' => '10.00',
            'status' => 'completed',
            'description' => 'test',
            'processed_at' => now(),
            'source' => 'order_paid',
            'rule_version' => '1.0.0',
            'currency' => 'IRR',
        ], $attrs);
    }

    /* ---------------- idempotency (§14 rule 8) ---------------- */

    public function test_duplicate_dispatch_with_same_key_creates_single_credit(): void
    {
        $user = $this->makeUser(0.0);

        $job = new ProcessReward($user->id, null, 'first_purchase_bonus', 25, 'test', 'dup-key-1');
        $job->handle();

        // Same idempotency key again (webhook retry / queue replay).
        $retry = new ProcessReward($user->id, null, 'first_purchase_bonus', 25, 'test', 'dup-key-1');
        $retry->handle();

        $this->assertDatabaseCount('payout_ledger', 1);
        $this->assertDatabaseCount('rewards', 1);
        $this->assertSame('25.00', (string) User::whereKey($user->id)->value('balance'));
    }

    public function test_deterministic_key_makes_crash_retry_a_noop(): void
    {
        $user = $this->makeUser(0.0);
        $order = $this->makeOrder($user);

        // Two jobs with identical business fields → identical key.
        (new ProcessReward($user->id, $order->id, 'first_purchase_bonus', 25, 't'))->handle();
        (new ProcessReward($user->id, $order->id, 'first_purchase_bonus', 25, 't'))->handle();

        $this->assertDatabaseCount('payout_ledger', 1);
        $this->assertSame('25.00', (string) User::whereKey($user->id)->value('balance'));
    }

    public function test_database_unique_index_enforces_idempotency_key(): void
    {
        $user = $this->makeUser(0.0);

        PayoutLedger::create($this->creditRow([
            'user_id' => $user->id,
            'idempotency_key' => 'dup-index-1',
        ]));

        $this->expectException(QueryException::class);
        PayoutLedger::create($this->creditRow([
            'user_id' => $user->id,
            'idempotency_key' => 'dup-index-1',
        ]));
    }

    public function test_negative_amount_is_ignored(): void
    {
        $user = $this->makeUser(100.00);

        (new ProcessReward($user->id, null, 'sponsor_bonus', -25, 'bad payload'))->handle();

        $this->assertDatabaseCount('payout_ledger', 0);
        $this->assertDatabaseCount('rewards', 0);
        $this->assertSame('100.00', (string) User::whereKey($user->id)->value('balance'));
    }

    public function test_zero_amount_creates_no_ledger_row(): void
    {
        $user = $this->makeUser(100.00);

        (new ProcessReward($user->id, null, 'sponsor_bonus', 0, 'zero'))->handle();

        $this->assertDatabaseCount('payout_ledger', 0);
        $this->assertSame('100.00', (string) User::whereKey($user->id)->value('balance'));
    }

    public function test_ledger_row_carries_full_audit_metadata(): void
    {
        $user = $this->makeUser(0.0);
        $order = $this->makeOrder($user);

        (new ProcessReward($user->id, $order->id, 'first_purchase_bonus', 5, 'audit'))->handle();

        $this->assertDatabaseHas('payout_ledger', [
            'user_id' => $user->id,
            'order_id' => $order->id,
            'source' => 'order_paid',
            'rule_version' => '1.0.0',
            'currency' => 'IRR',
            'status' => 'completed',
        ]);

        $row = PayoutLedger::first();
        $this->assertNotNull($row->idempotency_key);
        $this->assertNotEmpty($row->description);
        $this->assertNotNull($row->processed_at);
    }

    /* ---------------- append-only (§14 rule 12) ---------------- */

    public function test_ledger_update_throws(): void
    {
        $user = $this->makeUser(0.0);
        $row = PayoutLedger::create($this->creditRow([
            'user_id' => $user->id,
            'idempotency_key' => 'immutable-1',
        ]));

        $this->expectException(RuntimeException::class);
        $row->amount = '99999.99';
        $row->save();
    }

    public function test_ledger_delete_throws(): void
    {
        $user = $this->makeUser(0.0);
        $row = PayoutLedger::create($this->creditRow([
            'user_id' => $user->id,
            'idempotency_key' => 'immutable-2',
        ]));

        $this->expectException(RuntimeException::class);
        $row->delete();
    }

    public function test_reward_update_and_delete_throw(): void
    {
        $user = $this->makeUser(0.0);
        $reward = Reward::create([
            'user_id' => $user->id,
            'type' => 'first_purchase_bonus',
            'amount' => '10.00',
            'status' => 'completed',
        ]);

        try {
            $reward->amount = '1.00';
            $reward->save();
            $this->fail('Reward::save() must throw.');
        } catch (RuntimeException) {
        }

        $this->expectException(RuntimeException::class);
        $reward->delete();
    }

    /* ---------------- cycle-safe binary tree (§23: A→B→A) ---------------- */

    public function test_upline_terminates_on_cycle_a_b_a(): void
    {
        $aUser = $this->makeUser();
        $bUser = $this->makeUser();

        $B = \App\Models\BinaryTree::create([
            'user_id' => $bUser->id, 'parent_id' => null, 'position' => 'root',
            'left_volume' => '0.00', 'right_volume' => '0.00',
        ]);
        $A = \App\Models\BinaryTree::create([
            'user_id' => $aUser->id, 'parent_id' => $B->id, 'position' => 'left',
            'left_volume' => '0.00', 'right_volume' => '0.00',
        ]);
        // Corrupt data: close the loop A→B→A.
        $B->forceFill(['parent_id' => $A->id])->save();

        $upline = app(BinaryTreeService::class)->upline($aUser, 100);

        $this->assertCount(1, $upline);
        $this->assertSame($bUser->id, $upline[0]->id);
    }

    public function test_add_volume_terminates_on_cycle_a_b_a(): void
    {
        $aUser = $this->makeUser();
        $bUser = $this->makeUser();

        $B = \App\Models\BinaryTree::create([
            'user_id' => $bUser->id, 'parent_id' => null, 'position' => 'root',
            'left_volume' => '0.00', 'right_volume' => '0.00',
        ]);
        $A = \App\Models\BinaryTree::create([
            'user_id' => $aUser->id, 'parent_id' => $B->id, 'position' => 'left',
            'left_volume' => '0.00', 'right_volume' => '0.00',
        ]);
        $B->forceFill(['parent_id' => $A->id])->save();

        $service = app(BinaryTreeService::class);
        $service->addVolume($aUser, 100); // must terminate, not loop forever

        // A's own volume grows; B's leg (A is B's left child) grows; the cycle
        // back to A stops propagation before double-counting.
        $this->assertSame('100.00', (string) $A->fresh()->personal_volume);
        $this->assertSame('100.00', (string) $B->fresh()->left_volume);
    }

    public function test_find_slot_throws_on_cycle_instead_of_looping(): void
    {
        // A→B→C→A loop where every node is "full" so findSlot keeps descending.
        $u = collect(range(1, 6))->map(fn ($i) => $this->makeUser())->all();

        // Every node in the loop is "full" (both children present) so
        // findSlot keeps descending: A→B→C→A … until the visited-set guard fires.
        $nA = \App\Models\BinaryTree::create([
            'user_id' => $u[0]->id, 'parent_id' => null, 'position' => 'root',
            'left_volume' => '0.00', 'right_volume' => '0.00',
        ]);
        $nB = \App\Models\BinaryTree::create([
            'user_id' => $u[1]->id, 'parent_id' => $nA->id, 'position' => 'left',
            'left_volume' => '0.00', 'right_volume' => '0.00',
        ]);
        $nC = \App\Models\BinaryTree::create([
            'user_id' => $u[2]->id, 'parent_id' => $nB->id, 'position' => 'left',
            'left_volume' => '0.00', 'right_volume' => '0.00',
        ]);
        \App\Models\BinaryTree::create([
            'user_id' => $u[3]->id, 'parent_id' => $nA->id, 'position' => 'right',
            'left_volume' => '0.00', 'right_volume' => '0.00',
        ]);
        \App\Models\BinaryTree::create([
            'user_id' => $u[4]->id, 'parent_id' => $nB->id, 'position' => 'right',
            'left_volume' => '0.00', 'right_volume' => '0.00',
        ]);
        \App\Models\BinaryTree::create([
            'user_id' => $u[5]->id, 'parent_id' => $nC->id, 'position' => 'right',
            'left_volume' => '0.00', 'right_volume' => '0.00',
        ]);
        // Close the loop: A becomes C's LEFT child → descent A→B→C→A revisits A.
        $nA->forceFill(['parent_id' => $nC->id, 'position' => 'left'])->save();

        $this->expectException(RuntimeException::class);
        app(BinaryTreeService::class)->findSlot($nA);
    }

    public function test_upline_is_capped_at_max_depth_of_10(): void
    {
        $this->assertSame(10, BinaryTreeService::MAX_DEPTH);

        $service = app(BinaryTreeService::class);
        $prev = null;
        $leafUser = null;

        for ($i = 0; $i < 15; $i++) {
            $user = $this->makeUser();
            $leafUser = $user;
            $prev = \App\Models\BinaryTree::create([
                'user_id' => $user->id,
                'parent_id' => $prev?->id,
                'position' => $i === 0 ? 'root' : 'left',
                'left_volume' => '0.00',
                'right_volume' => '0.00',
            ]);
        }

        $upline = $service->upline($leafUser, 100);

        $this->assertCount(BinaryTreeService::MAX_DEPTH, $upline);
    }

    /* ---------------- multi-role permission (§10, §17) ---------------- */

    public function test_primary_role_grants_access(): void
    {
        $admin = Role::create(['name' => 'admin', 'description' => null]);
        $user = $this->makeUser();
        $user->forceFill(['role_id' => $admin->id])->save();

        $this->actingAs($user)->get('/__role_gate')->assertOk()->assertSee('ok');
    }

    public function test_pivot_role_grants_access_even_with_different_primary(): void
    {
        $buyer = Role::create(['name' => 'buyer', 'description' => null]);
        $admin = Role::create(['name' => 'admin', 'description' => null]);
        $user = $this->makeUser();
        $user->forceFill(['role_id' => $buyer->id])->save();
        $user->roles()->attach($admin->id);

        $this->actingAs($user)->get('/__role_gate')->assertOk()->assertSee('ok');
    }

    public function test_user_without_required_role_gets_403(): void
    {
        $buyer = Role::create(['name' => 'buyer', 'description' => null]);
        $user = $this->makeUser();
        $user->forceFill(['role_id' => $buyer->id])->save();

        $this->actingAs($user)->get('/__role_gate')->assertForbidden();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/__role_gate')->assertRedirect(route('login'));
    }

    public function test_has_any_role_accepts_array_of_roles(): void
    {
        $admin = Role::create(['name' => 'admin', 'description' => null]);
        $user = $this->makeUser();
        $user->forceFill(['role_id' => $admin->id])->save();

        $this->assertTrue($user->hasAnyRole(['admin', 'seller']));
        $this->assertFalse($user->hasAnyRole(['buyer', 'seller']));
    }
}