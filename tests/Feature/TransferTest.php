<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * OI-7 — user-to-user transfer endpoint, and OI-10 — rate limiting on it.
 *
 * Covers: atomic balance move with a paired ledger, self-transfer rejection,
 * insufficient-funds atomic rollback, replay/idempotency (same reference),
 * and the 429 on the 11th rapid call (10/min limiter).
 */
class TransferTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(float $balance = 0.0): User
    {
        return User::factory()->create([
            'email' => 't-'.uniqid().'@example.com',
            'balance' => $balance,
        ]);
    }

    private function auth(User $user): array
    {
        return ['Authorization' => 'Bearer '.$user->createToken('test')->plainTextToken];
    }

    public function test_transfer_moves_balance_and_writes_paired_ledger(): void
    {
        $from = $this->makeUser(100.00);
        $to = $this->makeUser(0.00);

        $this->withHeaders($this->auth($from))
            ->postJson('/api/v1/transfer', [
                'to_user_id' => $to->id,
                'amount' => 30.00,
                'reference' => 'ref-123',
            ])
            ->assertStatus(201)
            ->assertJsonPath('success', true);

        $this->assertSame(70.00, (float) $from->fresh()->balance);
        $this->assertSame(30.00, (float) $to->fresh()->balance);

        // One debit + one credit, sharing the same idempotency key.
        $key = sprintf('transfer:%d:%d:30.00:ref-123', $from->id, $to->id);
        $this->assertSame(2, \App\Models\PayoutLedger::where('idempotency_key', $key)->count());
    }

    public function test_transfer_to_self_is_rejected(): void
    {
        $user = $this->makeUser(100.00);

        $this->withHeaders($this->auth($user))
            ->postJson('/api/v1/transfer', ['to_user_id' => $user->id, 'amount' => 10.00])
            ->assertStatus(422);

        $this->assertSame(100.00, (float) $user->fresh()->balance, 'no balance may move on a rejected self-transfer');
    }

    public function test_insufficient_funds_is_rejected_atomically(): void
    {
        $from = $this->makeUser(10.00);
        $to = $this->makeUser(0.00);

        $this->withHeaders($this->auth($from))
            ->postJson('/api/v1/transfer', ['to_user_id' => $to->id, 'amount' => 50.00])
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        // Atomic rollback: neither side changed, and no ledger was written.
        $this->assertSame(10.00, (float) $from->fresh()->balance);
        $this->assertSame(0.00, (float) $to->fresh()->balance);
        $this->assertSame(0, \App\Models\PayoutLedger::count());
    }

    public function test_replayed_transfer_with_same_reference_is_a_no_op(): void
    {
        $from = $this->makeUser(100.00);
        $to = $this->makeUser(0.00);
        $body = ['to_user_id' => $to->id, 'amount' => 20.00, 'reference' => 'unique-ref'];

        $this->withHeaders($this->auth($from))->postJson('/api/v1/transfer', $body)->assertStatus(201);
        // Replay the exact same transfer (same reference → same idempotency key).
        $this->withHeaders($this->auth($from))->postJson('/api/v1/transfer', $body)->assertStatus(201);

        // Only one debit was applied.
        $this->assertSame(80.00, (float) $from->fresh()->balance);
        $this->assertSame(20.00, (float) $to->fresh()->balance);
    }

    public function test_rapid_transfers_hit_the_rate_limit(): void
    {
        $from = $this->makeUser(100000.00);
        $to = $this->makeUser(0.00);
        $body = ['to_user_id' => $to->id, 'amount' => 1.00];

        // The 'transfer' limiter allows 10/min — the 11th call must be 429.
        $status = null;
        for ($i = 0; $i < 11; $i++) {
            $status = $this->withHeaders($this->auth($from))->postJson('/api/v1/transfer', $body)->status();
        }

        $this->assertSame(429, $status, 'the 11th rapid transfer must be rate-limited');
    }
}