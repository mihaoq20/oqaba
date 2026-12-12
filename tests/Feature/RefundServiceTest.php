<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\PayoutLedger;
use App\Models\User;
use App\Services\OrderRefundService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

/**
 * Phase 1 — Refund / chargeback scenarios (master prompt §14 rules 8 & 12, §23).
 *
 * Every refund produces append-only reversal rows (never edits), exact decimal
 * accounting (Σ reversals ≡ min(requested, paid-out)), capped over-refunds,
 * and guaranteed no-op replays via unique idempotency keys.
 */
class RefundServiceTest extends TestCase
{
    use RefreshDatabase;

    private OrderRefundService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(OrderRefundService::class);
    }

    private function makeUser(float $balance = 0.0): User
    {
        $user = User::factory()->create(['email' => 'user-'.uniqid().'@example.com']);
        $user->forceFill(['balance' => (string) $balance])->save();

        return $user;
    }

    private function paidOrder(User $buyer, string $final = '100.00'): Order
    {
        $order = Order::create([
            'order_number' => 'ORD-'.uniqid(),
            'user_id' => $buyer->id,
            'total_amount' => $final,
            'discount_amount' => '0.00',
            'final_amount' => $final,
            'status' => 'pending',
            'payment_method' => 'card',
            'payment_status' => 'pending',
        ]);

        $order->forceFill(['payment_status' => 'paid'])->saveQuietly();

        return $order->fresh();
    }

    private function credit(User $user, Order $order, string $amount, string $type = 'first_purchase_bonus'): PayoutLedger
    {
        return PayoutLedger::create([
            'user_id' => $user->id,
            'order_id' => $order->id,
            'reward_type' => $type,
            'amount' => $amount,
            'status' => 'completed',
            'description' => 'test credit',
            'processed_at' => now(),
            'idempotency_key' => 'test-credit:'.$user->id.':'.$order->id.':'.$type,
            'source' => 'order_paid',
            'rule_version' => '1.0.0',
            'currency' => 'IRR',
        ]);
    }

    private function balanceOf(User $user): string
    {
        return (string) User::whereKey($user->id)->value('balance');
    }

    private function reversalsFor(Order $order): \Illuminate\Database\Eloquent\Collection
    {
        return PayoutLedger::where('order_id', $order->id)->whereNotNull('reversal_of')->get();
    }

    public function test_full_refund_creates_exact_reversal_and_decrements_balance(): void
    {
        $buyer = $this->makeUser(100.00);
        $order = $this->paidOrder($buyer, '100.00');
        $credit = $this->credit($buyer, $order, '50.00');

        $result = $this->service->refund($order);

        $this->assertSame('100.00', $result['refunded']);
        $this->assertSame('100.00', $result['cumulative']);
        $this->assertSame(1, $result['reversals']);
        $this->assertSame('refunded', $result['status']);

        $this->assertSame(-50.00, (float) $this->reversalsFor($order)->sum('amount'));
        $reversal = $this->reversalsFor($order)->first();
        $this->assertSame($credit->id, $reversal->reversal_of);
        $this->assertSame('50.00', $this->balanceOf($buyer));

        $fresh = $order->fresh();
        $this->assertSame('refunded', $fresh->payment_status);
        $this->assertSame('100.00', (string) $fresh->refunded_amount);
    }

    public function test_two_partial_refunds_summing_to_full_end_refunded(): void
    {
        $buyer = $this->makeUser(100.00);
        $order = $this->paidOrder($buyer, '100.00');
        $this->credit($buyer, $order, '50.00');

        $first = $this->service->refund($order, '20.00');
        $this->assertSame('partially_refunded', $first['status']);
        $this->assertSame('20.00', $first['cumulative']);
        $this->assertSame(-20.00, (float) $this->reversalsFor($order)->sum('amount'));

        $second = $this->service->refund($order); // rest (80.00)
        $this->assertSame('refunded', $second['status']);
        $this->assertSame('100.00', $second['cumulative']);

        // Total reversals never exceed what was paid out (50.00).
        $this->assertSame(-50.00, (float) $this->reversalsFor($order)->sum('amount'));
        $this->assertSame('50.00', $this->balanceOf($buyer));
    }

    public function test_over_refund_is_capped_at_paid_amount(): void
    {
        $buyer = $this->makeUser(100.00);
        $order = $this->paidOrder($buyer, '100.00');
        $this->credit($buyer, $order, '30.00');

        $result = $this->service->refund($order, '250.00'); // far above paid

        $this->assertSame('100.00', $result['cumulative']);
        $this->assertSame('refunded', $result['status']);
        $this->assertSame(-30.00, (float) $this->reversalsFor($order)->sum('amount'));
        $this->assertSame('70.00', $this->balanceOf($buyer));
    }

    public function test_zero_amount_refund_is_a_noop(): void
    {
        $buyer = $this->makeUser(100.00);
        $order = $this->paidOrder($buyer, '100.00');
        $this->credit($buyer, $order, '50.00');

        $result = $this->service->refund($order, '0.00');

        $this->assertSame(0, $result['reversals']);
        $this->assertSame('0.00', $result['refunded']);
        $this->assertSame(0, $this->reversalsFor($order)->count());
        $this->assertSame('100.00', $this->balanceOf($buyer));
        $this->assertSame('paid', $order->fresh()->payment_status);
    }

    public function test_refund_on_unpaid_order_is_rejected(): void
    {
        $buyer = User::factory()->create(['email' => 'buyer-'.uniqid().'@example.com']);

        $order = Order::create([
            'order_number' => 'ORD-'.uniqid(),
            'user_id' => $buyer->id,
            'total_amount' => '100.00',
            'discount_amount' => '0.00',
            'final_amount' => '100.00',
            'status' => 'pending',
            'payment_method' => 'card',
            'payment_status' => 'pending',
        ]);

        $this->expectException(RuntimeException::class);
        $this->service->refund($order);
    }

    public function test_replaying_a_fully_refunded_order_is_a_noop(): void
    {
        $buyer = $this->makeUser(100.00);
        $order = $this->paidOrder($buyer, '100.00');
        $this->credit($buyer, $order, '50.00');

        $this->service->refund($order);
        $replay = $this->service->refund($order); // webhook retry after full refund

        $this->assertSame(0, $replay['reversals']);
        $this->assertSame('0.00', $replay['refunded']);
        $this->assertSame(1, $this->reversalsFor($order)->count()); // no second reversal
        $this->assertSame('50.00', $this->balanceOf($buyer));
    }

    public function test_duplicate_idempotency_key_blocks_second_reversal(): void
    {
        $buyer = $this->makeUser(100.00);
        $order = $this->paidOrder($buyer, '100.00');
        $credit = $this->credit($buyer, $order, '50.00');

        // Simulate a crash-retry where this refund step was already written
        // under the same cumulative key: the service must detect it and no-op.
        PayoutLedger::create([
            'user_id' => $buyer->id,
            'order_id' => $order->id,
            'reward_type' => 'first_purchase_bonus',
            'amount' => '-20.00',
            'status' => 'completed',
            'description' => 'replayed reversal',
            'processed_at' => now(),
            'idempotency_key' => 'refund:'.$order->id.':20.00:rev:'.$credit->id,
            'source' => 'refund',
            'rule_version' => '1.0.0',
            'currency' => 'IRR',
            'reversal_of' => $credit->id,
        ]);

        $result = $this->service->refund($order, '20.00');

        $this->assertSame(0, $result['reversals']);
        $this->assertSame('100.00', $this->balanceOf($buyer)); // untouched
    }

    public function test_pro_rata_reversal_split_across_multiple_payouts(): void
    {
        $sponsor = $this->makeUser(100.00);
        $buyer = $this->makeUser(100.00);

        $order = $this->paidOrder($buyer, '100.00');
        $a = $this->credit($sponsor, $order, '60.00', 'sponsor_bonus');
        $b = $this->credit($buyer, $order, '40.00', 'first_purchase_bonus');

        $result = $this->service->refund($order, '50.00'); // half of the order

        $this->assertSame('partially_refunded', $result['status']);
        $this->assertSame(2, $result['reversals']);

        $bySource = $this->reversalsFor($order)->keyBy('reversal_of');
        $this->assertSame(-30.00, (float) $bySource[$a->id]->amount);
        $this->assertSame(-20.00, (float) $bySource[$b->id]->amount);
        $this->assertSame(-50.00, (float) $this->reversalsFor($order)->sum('amount'));

        $this->assertSame('70.00', $this->balanceOf($sponsor));
        $this->assertSame('80.00', $this->balanceOf($buyer));
    }

    public function test_repeated_partials_cannot_reverse_more_than_credited(): void
    {
        $buyer = $this->makeUser(100.00);
        $order = $this->paidOrder($buyer, '100.00');
        $this->credit($buyer, $order, '50.00');

        $first = $this->service->refund($order, '40.00');
        $second = $this->service->refund($order, '40.00'); // only 10.00 of payout remains

        $this->assertSame('partially_refunded', $first['status']);
        $this->assertSame('partially_refunded', $second['status']);
        $this->assertSame(-50.00, (float) $this->reversalsFor($order)->sum('amount'));
        $this->assertSame('50.00', $this->balanceOf($buyer));
    }

    public function test_original_credit_rows_are_never_mutated_by_refund(): void
    {
        $buyer = $this->makeUser(100.00);
        $order = $this->paidOrder($buyer, '100.00');
        $credit = $this->credit($buyer, $order, '50.00');

        $this->service->refund($order);

        $fresh = PayoutLedger::find($credit->id);
        $this->assertSame('50.00', (string) $fresh->amount);
        $this->assertNull($fresh->reversal_of);
    }
}