<?php

namespace Tests\Feature\Api;

use App\Models\Reward;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\EcommerceSeeder;
use Tests\TestCase;

/**
 * API v1 — Reward history and summary.
 *
 *     GET /api/v1/rewards
 *     GET /api/v1/rewards/summary
 */
class RewardTest extends TestCase
{
    use EcommerceSeeder;
    use RefreshDatabase;

    private function makeReward(User $user, array $overrides = []): Reward
    {
        return Reward::create(array_merge([
            'user_id' => $user->id,
            'type' => 'pair',
            'amount' => 1800000,
            'status' => 'completed',
        ], $overrides));
    }

    public function test_authenticated_user_can_list_rewards(): void
    {
        $user = $this->makeCustomer();
        $this->makeReward($user, ['type' => 'pair', 'amount' => 1800000]);
        $this->makeReward($user, ['type' => 'balance', 'amount' => 500000]);

        $response = $this->actingAs($user)->getJson('/api/v1/rewards');

        $response->assertOk()
            ->assertJsonStructure(['data', 'current_page', 'per_page', 'total'])
            ->assertJsonCount(2, 'data');
    }

    public function test_rewards_can_be_filtered_by_type(): void
    {
        $user = $this->makeCustomer();
        $this->makeReward($user, ['type' => 'pair']);
        $this->makeReward($user, ['type' => 'balance']);

        $response = $this->actingAs($user)->getJson('/api/v1/rewards?type=pair');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.type', 'pair');
    }

    public function test_rewards_can_be_filtered_by_status(): void
    {
        $user = $this->makeCustomer();
        $this->makeReward($user, ['status' => 'completed']);
        $this->makeReward($user, ['status' => 'pending']);

        $response = $this->actingAs($user)->getJson('/api/v1/rewards?status=completed');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'completed');
    }

    public function test_rewards_support_pagination(): void
    {
        $user = $this->makeCustomer();
        for ($i = 0; $i < 25; $i++) {
            $this->makeReward($user);
        }

        $response = $this->actingAs($user)->getJson('/api/v1/rewards?per_page=10&page=1');

        $response->assertOk()
            ->assertJsonCount(10, 'data')
            ->assertJsonPath('total', 25)
            ->assertJsonPath('last_page', 3);
    }

    public function test_user_cannot_see_other_users_rewards(): void
    {
        $user1 = $this->makeCustomer();
        $user2 = $this->makeCustomer();
        $this->makeReward($user2, ['type' => 'pair']);

        $response = $this->actingAs($user1)->getJson('/api/v1/rewards');

        $response->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_guest_cannot_access_rewards(): void
    {
        $this->getJson('/api/v1/rewards')->assertUnauthorized();
    }

    public function test_reward_summary_returns_totals(): void
    {
        $user = $this->makeCustomer();
        $this->makeReward($user, ['type' => 'pair', 'amount' => 1800000, 'status' => 'completed']);
        $this->makeReward($user, ['type' => 'balance', 'amount' => 500000, 'status' => 'completed']);
        $this->makeReward($user, ['type' => 'pair', 'amount' => 200000, 'status' => 'pending']);

        $response = $this->actingAs($user)->getJson('/api/v1/rewards/summary');

        $response->assertOk()
            ->assertJsonPath('data.total', 2500000)
            ->assertJsonPath('data.completed', 2300000)
            ->assertJsonPath('data.pending', 200000);
    }

    public function test_reward_summary_includes_breakdown_by_type(): void
    {
        $user = $this->makeCustomer();
        $this->makeReward($user, ['type' => 'pair', 'amount' => 1800000]);
        $this->makeReward($user, ['type' => 'pair', 'amount' => 900000]);
        $this->makeReward($user, ['type' => 'balance', 'amount' => 500000]);

        $response = $this->actingAs($user)->getJson('/api/v1/rewards/summary');

        $response->assertOk()
            ->assertJsonPath('data.by_type.pair.total', 2700000)
            ->assertJsonPath('data.by_type.pair.count', 2)
            ->assertJsonPath('data.by_type.balance.total', 500000);
    }

    public function test_guest_cannot_access_reward_summary(): void
    {
        $this->getJson('/api/v1/rewards/summary')->assertUnauthorized();
    }
}