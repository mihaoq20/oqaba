<?php

namespace Tests\Feature;

use App\Models\BinaryTree;
use App\Models\Order;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 1 — Reward Engine.
 *
 * Covers the full reward flow: order paid → tree placement → pair/balance
 * bonuses → sponsor bonus → first-purchase bonus.
 */
class RewardEngineTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(array $overrides = []): User
    {
        return User::factory()->create(array_merge([
            'email' => 'user-'.uniqid().'@example.com',
        ], $overrides));
    }

    private function setRate(string $key, int $value): void
    {
        Setting::set($key, $value);
    }

    public function test_paid_order_places_buyer_in_tree(): void
    {
        $buyer = $this->makeUser();

        $order = Order::create([
            'order_number' => 'ORD-'.uniqid(),
            'user_id' => $buyer->id,
            'total_amount' => 100.00,
            'discount_amount' => 0.00,
            'final_amount' => 100.00,
            'status' => 'pending',
            'payment_method' => 'card',
            'payment_status' => 'pending',
        ]);

        // Simulate payment status change to "paid".
        $order->update(['payment_status' => 'paid']);

        $this->assertDatabaseHas('binary_tree', [
            'user_id' => $buyer->id,
            'position' => 'root',
        ]);
    }

    public function test_paid_order_credits_sponsor_bonus(): void
    {
        $sponsor = $this->makeUser();
        $buyer = $this->makeUser(['referred_by' => $sponsor->id]);

        $this->setRate('sponsor_bonus_percent', 10);

        $order = Order::create([
            'order_number' => 'ORD-'.uniqid(),
            'user_id' => $buyer->id,
            'total_amount' => 100.00,
            'discount_amount' => 0.00,
            'final_amount' => 100.00,
            'status' => 'pending',
            'payment_method' => 'card',
            'payment_status' => 'pending',
        ]);

        // Simulate payment status change to "paid".
        $order->update(['payment_status' => 'paid']);

        // The buyer should be placed under the sponsor.
        $this->assertDatabaseHas('binary_tree', [
            'user_id' => $buyer->id,
            'parent_id' => $sponsor->id,
        ]);

        // The sponsor should receive a 10% bonus (10.00).
        $this->assertDatabaseHas('payout_ledger', [
            'user_id' => $sponsor->id,
            'reward_type' => 'sponsor_bonus',
            'amount' => 10.00,
        ]);
    }

    public function test_paid_order_credits_first_purchase_bonus(): void
    {
        $buyer = $this->makeUser();

        $this->setRate('first_purchase_bonus_percent', 5);

        $order = Order::create([
            'order_number' => 'ORD-'.uniqid(),
            'user_id' => $buyer->id,
            'total_amount' => 200.00,
            'discount_amount' => 0.00,
            'final_amount' => 200.00,
            'status' => 'pending',
            'payment_method' => 'card',
            'payment_status' => 'pending',
        ]);

        // Simulate payment status change to "paid".
        $order->update(['payment_status' => 'paid']);

        // The buyer should receive a 5% first-purchase bonus (10.00).
        $this->assertDatabaseHas('payout_ledger', [
            'user_id' => $buyer->id,
            'reward_type' => 'first_purchase_bonus',
            'amount' => 10.00,
        ]);
    }

    public function test_paid_order_credits_pair_bonus_when_legs_match(): void
    {
        $sponsor = $this->makeUser();
        $buyer1 = $this->makeUser(['referred_by' => $sponsor->id]);
        $buyer2 = $this->makeUser(['referred_by' => $sponsor->id]);

        $this->setRate('pair_bonus_percent', 10);

        // Place both buyers under the sponsor.
        $treeService = app(\App\Services\BinaryTreeService::class);
        $treeService->place($sponsor);
        $treeService->place($buyer1, $sponsor);
        $treeService->place($buyer2, $sponsor);

        // Buyer 1 makes a purchase of 100.
        $order1 = Order::create([
            'order_number' => 'ORD-'.uniqid(),
            'user_id' => $buyer1->id,
            'total_amount' => 100.00,
            'discount_amount' => 0.00,
            'final_amount' => 100.00,
            'status' => 'pending',
            'payment_method' => 'card',
            'payment_status' => 'pending',
        ]);
        $order1->update(['payment_status' => 'paid']);

        // Buyer 2 makes a purchase of 100 (completes the pair).
        $order2 = Order::create([
            'order_number' => 'ORD-'.uniqid(),
            'user_id' => $buyer2->id,
            'total_amount' => 100.00,
            'discount_amount' => 0.00,
            'final_amount' => 100.00,
            'status' => 'pending',
            'payment_method' => 'card',
            'payment_status' => 'pending',
        ]);
        $order2->update(['payment_status' => 'paid']);

        // The sponsor should receive a pair bonus for the matched leg.
        $this->assertDatabaseHas('payout_ledger', [
            'user_id' => $sponsor->id,
            'reward_type' => 'pair_bonus',
        ]);
    }

    public function test_unpaid_order_does_not_trigger_rewards(): void
    {
        $buyer = $this->makeUser();

        $order = Order::create([
            'order_number' => 'ORD-'.uniqid(),
            'user_id' => $buyer->id,
            'total_amount' => 100.00,
            'discount_amount' => 0.00,
            'final_amount' => 100.00,
            'status' => 'pending',
            'payment_method' => 'card',
            'payment_status' => 'pending',
        ]);

        // No payment status change, so no rewards should be triggered.
        $this->assertDatabaseCount('binary_tree', 0);
        $this->assertDatabaseCount('payout_ledger', 0);
    }
}