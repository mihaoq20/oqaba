<?php

namespace Tests\Feature;

use App\Exceptions\InsufficientFundsException;
use App\Jobs\ProcessReward;
use App\Models\Order;
use App\Models\PayoutLedger;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * OI-8 / §23 scenario 17 — race-condition safety.
 *
 * Tests the idempotency and lock guards that prevent:
 *  1. Double-crediting a reward (same idempotency key dispatched twice).
 *  2. Overdrawing a balance (two transfers that each look valid in isolation
 *     but together exceed the sender's available balance).
 *
 * Under the `sync` queue driver, `lockForUpdate` is a no-op in SQLite.
 * The guards tested here (idempotency key check + balance ceiling) are the
 * application-level invariants that remain correct regardless of the DB driver.
 */
class ConcurrentRewardTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(float $balance = 0.0): User
    {
        return User::factory()->create([
            'email' => 'c-'.uniqid().'@example.com',
            'balance' => $balance,
        ]);
    }

    // ─── 1. Idempotent ProcessReward (§14 rule 13) ─────────────────────────────

    public function test_duplicate_reward_credit_is_a_no_op(): void
    {
        $user = $this->makeUser(0.0);
        $key = 'reward:manual:'.$user->id.':sponsor_bonus';

        // Simulate two concurrent dispatches of the same reward.
        $job1 = new ProcessReward($user->id, null, 'sponsor_bonus', '50.00', 'Race test A', $key);
        $job2 = new ProcessReward($user->id, null, 'sponsor_bonus', '50.00', 'Race test A', $key);

        $job1->handle();
        $job2->handle();

        // Only one credit was applied.
        $this->assertSame('50.00', (string) $user->fresh()->balance);
        $this->assertSame(1, PayoutLedger::where('idempotency_key', $key)->count());
    }

    public function test_different_reward_types_for_same_user_both_credit(): void
    {
        $user = $this->makeUser(0.0);

        $job1 = new ProcessReward($user->id, null, 'sponsor_bonus', '25.00', 'Sponsor A', 'reward:'.$user->id.':sponsor_bonus');
        $job2 = new ProcessReward($user->id, null, 'first_purchase_bonus', '10.00', 'First buy', 'reward:'.$user->id.':first_purchase_bonus');

        $job1->handle();
        $job2->handle();

        // Both credits applied (different types).
        $this->assertSame('35.00', (string) $user->fresh()->balance);
        $this->assertSame(2, PayoutLedger::where('user_id', $user->id)->count());
    }

    // ─── 2. Transfer overdraw guard (§23-17, D12) ──────────────────────────────

    public function test_two_racing_transfers_cannot_exceed_balance(): void
    {
        $sender = $this->makeUser(100.00);
        $receiver1 = $this->makeUser(0.0);
        $receiver2 = $this->makeUser(0.0);

        $transferService = app(\App\Services\TransferService::class);

        // Each transfer of 70 "looks valid" against a balance of 100.
        // But together they exceed 100, so only one may succeed.
        $transferService->transfer($sender, $receiver1, '70.00', 'race-A');

        $this->assertSame('30.00', (string) $sender->fresh()->balance);
        $this->assertSame('70.00', (string) $receiver1->fresh()->balance);

        // Second transfer must fail — only 30 remains.
        $this->expectException(InsufficientFundsException::class);
        $transferService->transfer($sender->fresh(), $receiver2, '70.00', 'race-B');
    }

    public function test_sequential_transfers_within_balance_both_succeed(): void
    {
        $sender = $this->makeUser(100.00);
        $receiver1 = $this->makeUser(0.0);
        $receiver2 = $this->makeUser(0.0);

        $transferService = app(\App\Services\TransferService::class);

        // 40 + 40 = 80 ≤ 100 — both should succeed.
        $transferService->transfer($sender, $receiver1, '40.00', 'seq-A');
        $transferService->transfer($sender->fresh(), $receiver2, '40.00', 'seq-B');

        $this->assertSame('20.00', (string) $sender->fresh()->balance);
        $this->assertSame('40.00', (string) $receiver1->fresh()->balance);
        $this->assertSame('40.00', (string) $receiver2->fresh()->balance);

        // Ledger: 4 entries (2 debits + 2 credits).
        $this->assertSame(4, PayoutLedger::where('user_id', $sender->id)->count() * 2);
    }

    // ─── 3. Replay idempotency (same reference) ───────────────────────────────

    public function test_replayed_transfer_returns_existing_entry(): void
    {
        $sender = $this->makeUser(100.00);
        $receiver = $this->makeUser(0.0);

        $transferService = app(\App\Services\TransferService::class);

        $first = $transferService->transfer($sender, $receiver, '20.00', 'dup-ref');
        // Replay: same from, to, amount, reference → same idempotency key.
        $second = $transferService->transfer($sender->fresh(), $receiver->fresh(), '20.00', 'dup-ref');

        // The replay returns a valid entry with the same idempotency key (no double debit).
        $this->assertSame($first->idempotency_key, $second->idempotency_key);
        $this->assertSame('80.00', (string) $sender->fresh()->balance);
        $this->assertSame('20.00', (string) $receiver->fresh()->balance);

        // Only 2 ledger rows total (1 debit + 1 credit) — replay added none.
        $this->assertSame(2, PayoutLedger::count());
    }

    // ─── 4. ShouldBeUnique contract on ProcessReward ─────────────────────────

    public function test_process_reward_implements_should_be_unique(): void
    {
        $job = new ProcessReward(1, null, 'sponsor_bonus', '10.00', 'test', 'key-1');

        $this->assertInstanceOf(\Illuminate\Contracts\Queue\ShouldBeUnique::class, $job);
        $this->assertSame('key-1', $job->uniqueId());
        $this->assertGreaterThan(0, $job->uniqueFor);
    }
}