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

        $this->assertSame('3.00', $delta);
    }

    public function test_pair_bonus_delta_zero_when_stronger_leg_grows(): void
    {
        // Old: left=100, right=50 → min=50
        // New: left=150, right=50 → min=50
        // Delta = 50 - 50 = 0
        $delta = $this->service->pairBonusDelta(100, 50, 150, 50, 10);

        $this->assertSame('0.00', $delta);
    }

    public function test_balance_bonus_delta_when_imbalance_shrinks(): void
    {
        // Old: left=100, right=50 → imbalance=50
        // New: left=100, right=80 → imbalance=20
        // Reduction = 50 - 20 = 30
        $delta = $this->service->balanceBonusDelta(100, 50, 100, 80, 5);

        $this->assertSame('1.50', $delta);
    }

    public function test_balance_bonus_delta_zero_when_imbalance_grows(): void
    {
        // Old: left=100, right=50 → imbalance=50
        // New: left=150, right=50 → imbalance=100
        // Reduction = 50 - 100 = -50 (negative, so 0)
        $delta = $this->service->balanceBonusDelta(100, 50, 150, 50, 5);

        $this->assertSame('0.00', $delta);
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
        $this->assertSame('0.00', $updates[0]['old_left']);
        $this->assertSame('100.00', $updates[0]['new_left']);
    }

    public function test_find_slot_tie_breaks_by_exact_decimal_not_float(): void
    {
        // Regression guard for §14 rule 14 (no float math in tree comparison).
        //
        // Tree shape:
        //   root (sponsor)
        //   ├─ left:   nodeA (left_volume 0.1, right_volume 0.2)   ← exact total 0.30
        //   └─ right:  nodeB (personal_volume 0.3)                 ← exact total 0.30
        //
        // The two branch totals are EXACTLY equal as decimals (0.30 = 0.30),
        // but differ as IEEE-754 doubles: (0.1 + 0.2) = 0.30000000000000004
        // while (float) 0.3 = 0.299999999999999988897769753748…. A float-based
        // comparison would pick the right branch; the exact-decimal one must
        // treat them as a tie (compare <= 0) and descend LEFT.
        $sponsor = $this->makeUser();
        $sponsorNode = $this->service->place($sponsor);
        $nodeA = $this->rawNode($sponsorNode->id, 'left', ['left_volume' => '0.1', 'right_volume' => '0.2']);
        $this->rawNode($sponsorNode->id, 'right', ['personal_volume' => '0.3']);

        $newBuyer = $this->makeUser();
        $node = $this->service->place($newBuyer, $sponsor);

        $this->assertSame($nodeA->id, $node->parent_id, 'Exact-decimal tie must descend into the left branch, not the right.');
        $this->assertSame('left', $node->position);
        $this->assertSame(2, (int) $node->level);
    }

    /**
     * Insert a binary-tree node with exact decimal volume strings (bypassing
     * the float round-trip of the DB column casts).
     */
    private function rawNode(?int $parentId, string $position, array $volumes): BinaryTree
    {
        return BinaryTree::create(array_merge([
            'user_id' => $this->makeUser()->id,
            'parent_id' => $parentId,
            'position' => $position,
            'level' => 1,
            'personal_volume' => '0.00',
            'left_volume' => '0.00',
            'right_volume' => '0.00',
        ], $volumes));
    }
}
