<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\PayoutLedger;
use App\Models\Referral;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 2 — Reward Engine financial-safety scenarios (master prompt §23).
 *
 * Regression coverage added in the autonomous continuation:
 *  - fractional (decimal) rates are applied exactly, never truncated;
 *  - a duplicate webhook / replayed order must credit at most once (§23-15);
 *  - unapproved rates credit nothing (§13.1);
 *  - repeat vs first purchase routing;
 *  - referral bonus goes to the referrer distinct from the sponsor (§16).
 */
class RewardEngineSafetyTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(array $overrides = []): User
    {
        return User::factory()->create(array_merge([
            'email' => 'safety-'.uniqid().'@example.com',
        ], $overrides));
    }

    private function setRate(string $key, string|int $value): void
    {
        Setting::set($key, $value);
    }

    private function paidOrder(User $buyer, float $amount): Order
    {
        $order = Order::create([
            'order_number' => 'ORD-'.uniqid(),
            'user_id' => $buyer->id,
            'total_amount' => $amount,
            'discount_amount' => 0.00,
            'final_amount' => $amount,
            'status' => 'pending',
            'payment_method' => 'card',
            'payment_status' => 'pending',
        ]);

        $order->update(['payment_status' => 'paid']);

        return $order->fresh();
    }

    /**
     * §14-14 regression: a 3.5% rate must yield exactly 7.00 on 200.00.
     * With the old int-cast `rate()` this test fails (3% → 6.00).
     */
    public function test_fractional_rate_is_applied_exactly_not_truncated(): void
    {
        $sponsor = $this->makeUser();
        $buyer = $this->makeUser(['referred_by' => $sponsor->id]);

        $this->setRate('sponsor_bonus_percent', '3.5');
        $this->paidOrder($buyer, 200.00);

        $this->assertDatabaseHas('payout_ledger', [
            'user_id' => $sponsor->id,
            'reward_type' => 'sponsor_bonus',
            'amount' => 7.00,
        ]);
    }

    /**
     * §23-15 (duplicate webhook / replay): processing the same paid order a
     * second time must be a guaranteed no-op — one ledger row per type.
     */
    public function test_replayed_order_does_not_double_credit(): void
    {
        $buyer = $this->makeUser();

        $this->setRate('first_purchase_bonus_percent', 10);
        $order = $this->paidOrder($buyer, 100.00);

        // Simulate a duplicate payment webhook replaying the same event.
        app(\App\Services\RewardEngineService::class)->processOrder($order);

        $this->assertSame(
            1,
            PayoutLedger::where('user_id', $buyer->id)
                ->where('reward_type', 'first_purchase_bonus')
                ->where('order_id', $order->id)
                ->count(),
            'a replayed order must not create a second credit',
        );
        $this->assertSame(10.00, (float) $buyer->fresh()->balance);
    }

    /**
     * §13.1: no rate is approved by default — a paid order must place the
     * buyer in the tree but credit absolutely nothing.
     */
    public function test_unapproved_rates_credit_nothing(): void
    {
        $sponsor = $this->makeUser();
        $buyer = $this->makeUser(['referred_by' => $sponsor->id]);

        $this->paidOrder($buyer, 500.00);

        $this->assertDatabaseHas('binary_tree', ['user_id' => $buyer->id]);
        $this->assertDatabaseCount('payout_ledger', 0);
    }

    /**
     * First vs repeat purchase: the second paid order must be routed to the
     * repeat-purchase rate, not the first-purchase rate.
     */
    public function test_second_order_uses_repeat_purchase_rate(): void
    {
        $buyer = $this->makeUser();

        $this->setRate('first_purchase_bonus_percent', 5);
        $this->setRate('repeat_purchase_bonus_percent', 2);

        $first = $this->paidOrder($buyer, 200.00);
        $second = $this->paidOrder($buyer, 200.00);

        $this->assertDatabaseHas('payout_ledger', [
            'user_id' => $buyer->id,
            'order_id' => $first->id,
            'reward_type' => 'first_purchase_bonus',
            'amount' => 10.00,
        ]);
        $this->assertDatabaseHas('payout_ledger', [
            'user_id' => $buyer->id,
            'order_id' => $second->id,
            'reward_type' => 'repeat_purchase_bonus',
            'amount' => 4.00,
        ]);
        // No first-purchase row may exist for the second order.
        $this->assertSame(0, PayoutLedger::where('order_id', $second->id)
            ->where('reward_type', 'first_purchase_bonus')->count());
    }

    /**
     * Referral bonus must go to the referrer when it is a different user
     * from the direct sponsor (§16: معرف ≠ آپلاین).
     */
    public function test_referral_bonus_credited_to_distinct_referrer(): void
    {
        $referrer = $this->makeUser();
        $sponsor = $this->makeUser();
        $buyer = $this->makeUser(['referred_by' => $sponsor->id]);

        Referral::create([
            'referrer_id' => $referrer->id,
            'referred_id' => $buyer->id,
            'status' => 'accepted',
        ]);

        $this->setRate('referral_bonus_percent', 8);
        $this->paidOrder($buyer, 100.00);

        $this->assertDatabaseHas('payout_ledger', [
            'user_id' => $referrer->id,
            'reward_type' => 'referral_bonus',
            'amount' => 8.00,
        ]);
        // ...and the sponsor (a different person) must not receive it as a
        // referral bonus.
        $this->assertSame(0, PayoutLedger::where('user_id', $sponsor->id)
            ->where('reward_type', 'referral_bonus')->count());
    }

    /**
     * §23-18/19 (سقف پاداش + کفایت بودجه): the total payout on a single order
     * must never exceed the order's volume (default cap = 100%). An oversized
     * reward is clamped to the remaining budget — never over-paid.
     */
    public function test_per_order_payout_cannot_exceed_volume_cap(): void
    {
        $buyer = $this->makeUser();

        // A single 150% rate would pay 150.00 on a 100.00 order if unbounded.
        $this->setRate('first_purchase_bonus_percent', 150);
        $this->setRate('max_reward_percent_of_order', 100); // cap = 100.00

        $order = $this->paidOrder($buyer, 100.00);

        $row = PayoutLedger::where('order_id', $order->id)
            ->where('reward_type', 'first_purchase_bonus')
            ->first();

        $this->assertNotNull($row, 'a reward row should still be created');
        $this->assertSame(100.00, (float) $row->amount, 'the payout must be clamped to the cap');

        $total = (float) PayoutLedger::where('order_id', $order->id)->sum('amount');
        $this->assertLessThanOrEqual(100.00, $total, 'payout must never exceed the order volume');
    }

    /**
     * OI-2: a self-referral (buyer refers themselves) is a hard fraud signal.
     * The order must be flagged `suspicious` with a reason, and NOTHING is
     * credited — the fraud gate fires before any payout is computed or written
     * (D12: no `payout_ledger` row is created for a flagged order).
     */
    public function test_self_referral_flags_order_and_credits_nothing(): void
    {
        $sponsor = $this->makeUser();
        $buyer = $this->makeUser(['referred_by' => $sponsor->id]);

        $this->setRate('sponsor_bonus_percent', 10);
        $this->setRate('first_purchase_bonus_percent', 10);

        // The buyer attempts to refer themselves (a fraud ring signature).
        Referral::create([
            'referrer_id' => $buyer->id,
            'referred_id' => $buyer->id,
            'status' => 'accepted',
        ]);

        $order = $this->paidOrder($buyer, 100.00);

        $fresh = $order->fresh();
        $this->assertTrue((bool) $fresh->suspicious, 'the order must be flagged suspicious');
        $this->assertContains('self_referral', $fresh->fraud_reasons ?? [], 'the reason must be recorded');

        // D12 invariant: no ledger row, no balance movement for a flagged order.
        $this->assertDatabaseCount('payout_ledger', 0);
        $this->assertSame(0.0, (float) $buyer->fresh()->balance);
        $this->assertSame(0.0, (float) $sponsor->fresh()->balance);
    }

    /**
     * OI-3: the active `RateVersion` wins over the legacy `settings` value,
     * and the resulting ledger row is stamped with the active version string.
     */
    public function test_active_rate_version_overrides_legacy_setting_and_is_stamped(): void
    {
        $buyer = $this->makeUser();

        // Legacy Setting says 5%…
        $this->setRate('first_purchase_bonus_percent', 5);
        // …but the active versioned rate set says 10%.
        \App\Models\RateVersion::create([
            'version' => '2.0.0',
            'effective_from' => now()->startOfDay(),
            'rates' => ['first_purchase_bonus_percent' => 10],
            'is_active' => true,
        ]);

        $order = $this->paidOrder($buyer, 100.00);

        // The versioned rate (10% of 100 = 10.00) must win over 5% (= 5.00).
        $this->assertDatabaseHas('payout_ledger', [
            'user_id' => $buyer->id,
            'reward_type' => 'first_purchase_bonus',
            'amount' => 10.00,
        ]);
        // …and the row is auditable back to the version that produced it.
        $this->assertDatabaseHas('payout_ledger', [
            'order_id' => $order->id,
            'rule_version' => '2.0.0',
        ]);
    }

    /**
     * OI-3: only one rate version may be active at a time. Activating a new
     * version must deactivate the previous one.
     */
    public function test_only_one_rate_version_can_be_active(): void
    {
        \App\Models\RateVersion::create(['version' => '1.0.0', 'effective_from' => now()->startOfDay(), 'rates' => ['x' => 1], 'is_active' => true]);
        \App\Models\RateVersion::create(['version' => '1.1.0', 'effective_from' => now()->startOfDay(), 'rates' => ['x' => 2], 'is_active' => true]);

        $active = \App\Models\RateVersion::where('is_active', true)->get();
        $this->assertCount(1, $active, 'there must be exactly one active version');
        $this->assertSame('1.1.0', $active[0]->version);
    }
}