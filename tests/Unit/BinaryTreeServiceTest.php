<?php

namespace Tests\Unit;

use App\Models\BinaryTree;
use App\Models\User;
use App\Services\BinaryTreeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 1 — Binary Tree Service.
 *
 * Covers placement (root, left, right, deeper), idempotency, and the
 * pure bonus-delta functions.
 */
class BinaryTreeServiceTest extends TestCase
{
    use RefreshDatabase;

    private BinaryTreeService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(BinaryTreeService::class);
    }

    private function makeUser(string $email = null): User
    {
        return User::factory()->create([
            'email' => $email ?? 'user-'.uniqid().'@example.com',
        ]);
    }

    public function test_place_without_sponsor_creates_root(): void
    {
        $user = $this->makeUser();

        $node = $this->service->place($user);

        $this->assertDatabaseHas('binary_tree', [
            'user_id' => $user->id,
            'parent_id' => null,
            'position' => 'root',
            'level' => 0,
        ]);
    }

    public function test_place_with_sponsor_creates_left_child(): void
    {
        $sponsor = $this->makeUser();
        $buyer = $this->makeUser();

        $this->service->place($sponsor);
        $node = $this->service->place($buyer, $sponsor);

        $this->assertDatabaseHas('binary_tree', [
            'user_id' => $buyer->id,
            'parent_id' => $sponsor->id,
            'position' => 'left',
            'level' => 1,
        ]);
    }

    public function test_place_second_buyer_creates_right_child(): void
    {
        $sponsor = $this->makeUser();
        $buyer1 = $this->makeUser();
        $buyer2 = $this->makeUser();

        $this->service->place($sponsor);
        $this->service->place($buyer1, $sponsor);
        $node = $this->service->place($buyer2, $sponsor);

        $this->assertDatabaseHas('binary_tree', [
            'user_id' => $buyer2->id,
            'parent_id' => $sponsor->id,
            'position' => 'right',
            'level' => 1,
        ]);
    }

    public function test_place_is_idempotent(): void
    {
        $user = $this->makeUser();

        $node1 = $this->service->place($user);
        $node2 = $this->service->place($user);

        $this->assertSame($node1->id, $node2->id);
        $this->assertDatabaseCount('binary_tree', 1);
    }

    public function test_place_deeper_level(): void
    {
        $root = $this->makeUser();
        $level1 = $this->makeUser();
        $level2 = $this->makeUser();

        $this->service->place($root);
        $this->service->place($level1, $root);
        $node = $this->service->place($level2, $level1);

        $this->assertDatabaseHas('binary_tree', [
            'user_id' => $level2->id,
            'parent_id' => $level1->id,
            'position' => 'left',
            'level' => 2,
        ]);
    }

    public function test_pair_bonus_delta_when_weaker_leg_grows(): void
    {
        // Old: left=100, right=50 → min=50
        // New: left=100, right=80 → min=80
        // Delta = 80 - 50 = 30
        $delta = $this->service->pairBonusDelta(100, 50, 100, 80, 10);

        $this->assertSame(3.0, $delta);
    }

    public function test_pair_bonus_delta_zero_when_stronger_leg_grows(): void
    {
        // Old: left=100, right=50 → min=50
        // New: left=150, right=50 → min=50
        // Delta = 50 - 50 = 0
        $delta = $this->service->pairBonusDelta(100, 50, 150, 50, 10);

        $this->assertSame(0.0, $delta);
    }

    public function test_balance_bonus_delta_when_imbalance_shrinks(): void
    {
        // Old: left=100, right=50 → imbalance=50
        // New: left=100, right=80 → imbalance=20
        // Reduction = 50 - 20 = 30
        $delta = $this->service->balanceBonusDelta(100, 50, 100, 80, 5);

        $this->assertSame(1.5, $delta);
    }

    public function test_balance_bonus_delta_zero_when_imbalance_grows(): void
    {
        // Old: left=100, right=50 → imbalance=50
        // New: left=150, right=50 → imbalance=100
        // Reduction = 50 - 100 = -50 (negative, so 0)
        $delta = $this->service->balanceBonusDelta(100, 50, 150, 50, 5);

        $this->assertSame(0.0, $delta);
    }

    public function test_upline_returns_ancestors(): void
    {
        $root = $this->makeUser();
        $level1 = $this->makeUser();
        $level2 = $this->makeUser();

        $this->service->place($root);
        $this->service->place($level1, $root);
        $this->service->place($level2, $level1);

        $upline = $this->service->upline($level2, 7);

        $this->assertCount(2, $upline);
        $this->assertSame($level1->id, $upline[0]->id);
        $this->assertSame($root->id, $upline[1]->id);
    }

    public function test_add_volume_propagates_up_tree(): void
    {
        $root = $this->makeUser();
        $buyer = $this->makeUser();

        $this->service->place($root);
        $this->service->place($buyer, $root);

        $updates = $this->service->addVolume($buyer, 100.0);

        $this->assertCount(1, $updates);
        $this->assertSame($root->id, $updates[0]['user_id']);
        $this->assertSame('left', $updates[0]['leg']);
        $this->assertSame(0.0, $updates[0]['old_left']);
        $this->assertSame(100.0, $updates[0]['new_left']);
    }
}
