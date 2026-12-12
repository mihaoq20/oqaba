<?php

namespace Tests\Feature\Api;

use App\Models\Referral;
use App\Models\Reward;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\EcommerceSeeder;
use Tests\TestCase;

/**
 * API v1 — Referral dashboard.
 *
 *     GET /api/v1/referral
 */
class ReferralTest extends TestCase
{
    use EcommerceSeeder;
    use RefreshDatabase;

    public function test_authenticated_user_can_view_referral_dashboard(): void
    {
        $user = $this->makeCustomer();

        $response = $this->actingAs($user)->getJson('/api/v1/referral');

        $response->assertOk()
            ->assertJsonStructure(['data' => ['code', 'link', 'stats', 'referred', 'rewards']]);
    }

    public function test_referral_dashboard_shows_referral_code(): void
    {
        $user = $this->makeCustomer();

        $response = $this->actingAs($user)->getJson('/api/v1/referral');

        $response->assertOk()
            ->assertJsonPath('data.code', $user->referral_code);
    }

    public function test_referral_dashboard_shows_referred_users(): void
    {
        $referrer = $this->makeCustomer();
        $referred = $this->makeCustomer();

        Referral::create([
            'referrer_id' => $referrer->id,
            'referred_id' => $referred->id,
            'status' => 'pending',
        ]);

        $response = $this->actingAs($referrer)->getJson('/api/v1/referral');

        $response->assertOk()
            ->assertJsonPath('data.stats.total_referred', 1);
    }

    public function test_referral_dashboard_shows_rewards(): void
    {
        $user = $this->makeCustomer();
        Reward::create([
            'user_id' => $user->id,
            'type' => 'pair',
            'amount' => 1800000,
            'status' => 'completed',
        ]);

        $response = $this->actingAs($user)->getJson('/api/v1/referral');

        $response->assertOk()
            ->assertJsonPath('data.stats.rewards_count', 1)
            ->assertJsonPath('data.stats.rewards_total', 1800000);
    }

    public function test_guest_cannot_access_referral_dashboard(): void
    {
        $this->getJson('/api/v1/referral')->assertUnauthorized();
    }

    public function test_referral_dashboard_returns_empty_state_for_new_user(): void
    {
        $user = $this->makeCustomer();

        $response = $this->actingAs($user)->getJson('/api/v1/referral');

        $response->assertOk()
            ->assertJsonPath('data.stats.total_referred', 0)
            ->assertJsonPath('data.stats.rewards_count', 0)
            ->assertJsonPath('data.stats.rewards_total', 0);
    }
}