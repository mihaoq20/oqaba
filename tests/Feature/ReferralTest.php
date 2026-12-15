<?php

namespace Tests\Feature;

use App\Jobs\ProcessReward;
use App\Models\Referral;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Phase 5 — Affiliate & referral.
 *
 * Covers: registration with a valid referral code (creates Referral row,
 * links upline, credits the signup reward), invalid/self codes, and the
 * referral dashboard.
 */
class ReferralTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(array $overrides = []): User
    {
        return User::factory()->create(array_merge([
            'email' => 'user-'.uniqid().'@example.com',
        ], $overrides));
    }

    private function postRegistration(array $overrides = []): void
    {
        $this->post(route('register'), array_merge([
            'name' => 'New User',
            'email' => 'new-'.uniqid().'@example.com',
            'password' => 'secret-password',
            'password_confirmation' => 'secret-password',
        ], $overrides));
    }

    public function test_registering_with_valid_ref_code_records_referral(): void
    {
        Queue::fake();
        Setting::set('referral_reward_amount', 5);

        $referrer = $this->makeUser();
        $code = app(\App\Services\ReferralService::class)->generateCode($referrer);

        $this->postRegistration(['ref' => $code]);

        $this->assertAuthenticated();
        $this->assertDatabaseHas('referrals', [
            'referrer_id' => $referrer->id,
            'referred_id' => auth()->id(),
        ]);

        // New user's upline is linked.
        $this->assertSame($referrer->id, auth()->user()->referred_by);

        // Referrer credited with the signup reward.
        // §14 rule 14 — amount travels as an exact decimal string, never a float.
        Queue::assertPushed(ProcessReward::class, function (ProcessReward $job) use ($referrer) {
            return $job->userId === $referrer->id && $job->amount === '5.00';
        });
    }

    public function test_registering_with_invalid_ref_code_ignores_referral(): void
    {
        Queue::fake();
        Setting::set('referral_reward_amount', 5);

        $this->postRegistration(['ref' => 'DOESNOTEXIST']);

        $this->assertAuthenticated();
        $this->assertDatabaseCount('referrals', 0);
        $this->assertNull(auth()->user()->referred_by);
        Queue::assertNothingPushed();
    }

    public function test_self_referral_is_ignored(): void
    {
        Queue::fake();
        Setting::set('referral_reward_amount', 5);

        $referrer = $this->makeUser();
        $code = app(\App\Services\ReferralService::class)->generateCode($referrer);

        // Simulate the new user being the same account (self referral guard).
        $newUser = $this->makeUser();
        $referral = app(\App\Services\ReferralService::class)->register($newUser, $newUser);

        $this->assertNull($referral);
        $this->assertDatabaseCount('referrals', 0);
    }

    public function test_referral_dashboard_renders_for_logged_in_user(): void
    {
        $user = $this->makeUser();

        $response = $this->actingAs($user)->get(route('referral.index'));

        $response->assertOk();
        $response->assertViewHas('referralLink');
        $response->assertViewHas('referrals');
    }

    public function test_referral_link_contains_referral_code(): void
    {
        $user = $this->makeUser();
        $service = app(\App\Services\ReferralService::class);
        $code = $service->generateCode($user);

        $this->assertStringContainsString('ref='.$code, $service->link($user));
    }
}