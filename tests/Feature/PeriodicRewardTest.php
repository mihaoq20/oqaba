<?php

namespace Tests\Feature;

use App\Models\PayoutLedger;
use App\Models\Setting;
use App\Models\User;
use App\Services\PeriodicRewardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * OI-6 — periodic rewards (daily/weekly/monthly bonuses).
 *
 * Verifies: per-period idempotency (same period → one credit; new period →
 * a fresh credit), the deterministic `periodic:{user}:{type}:{period_start}`
 * idempotency key, the per-period cap clamp, feature-flag off => no credit,
 * and that the `rewards:periodic` command drives the same engine.
 */
class PeriodicRewardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // The `array` cache persists for the whole process; clear the settings
        // map so each test reads a clean (fresh-per-test DB) settings state.
        Cache::forget(Setting::CACHE_KEY);
    }

    private function user(): User
    {
        return User::factory()->create([
            'email' => 'pc-'.uniqid().'@example.com',
            'balance' => 0.0,
        ]);
    }

    public function test_daily_bonus_is_credited_with_a_deterministic_key(): void
    {
        Setting::set('periodic_bonus_daily_enabled', true);
        Setting::set('periodic_bonus_daily_amount', 50.00);

        $user = $this->user();
        $now = Carbon::parse('2026-12-14 12:30:00');

        app(PeriodicRewardService::class)->creditDue($user, $now);

        $this->assertSame('50.00', (string) $user->fresh()->balance);

        $expectedKey = 'periodic:'.$user->id.':daily_bonus:'.$now->startOfDay()->toDateString();
        $this->assertSame(1, PayoutLedger::where('idempotency_key', $expectedKey)->count());
        $this->assertSame('daily_bonus', PayoutLedger::first()->reward_type);
    }

    public function test_same_period_is_idempotent(): void
    {
        Setting::set('periodic_bonus_daily_enabled', true);
        Setting::set('periodic_bonus_daily_amount', 50.00);

        $user = $this->user();
        $now = Carbon::parse('2026-12-14 12:30:00');
        $svc = app(PeriodicRewardService::class);

        $svc->creditDue($user, $now);
        $svc->creditDue($user, $now); // re-run within the same day

        $this->assertSame('50.00', (string) $user->fresh()->balance, 'a re-run in the same period must be a no-op');
        $this->assertSame(1, PayoutLedger::count());
    }

    public function test_a_new_period_allows_a_fresh_credit(): void
    {
        Setting::set('periodic_bonus_daily_enabled', true);
        Setting::set('periodic_bonus_daily_amount', 50.00);

        $user = $this->user();
        $svc = app(PeriodicRewardService::class);

        $svc->creditDue($user, Carbon::parse('2026-12-14 23:50:00'));
        $svc->creditDue($user, Carbon::parse('2026-12-15 00:10:00')); // next day

        $this->assertSame('100.00', (string) $user->fresh()->balance, 'a new period yields a fresh credit');
        $this->assertSame(2, PayoutLedger::count());
    }

    public function test_cap_clamps_the_bonus_amount(): void
    {
        Setting::set('periodic_bonus_weekly_enabled', true);
        Setting::set('periodic_bonus_weekly_amount', 200.00);
        Setting::set('periodic_bonus_weekly_cap', 75.00);

        $user = $this->user();

        app(PeriodicRewardService::class)->creditDue($user, Carbon::parse('2026-12-14 12:30:00'));

        $this->assertSame('75.00', (string) $user->fresh()->balance, 'payout must be clamped to the cap');
    }

    public function test_disabled_bonus_pays_nothing(): void
    {
        Setting::set('periodic_bonus_monthly_enabled', false);
        Setting::set('periodic_bonus_monthly_amount', 500.00);

        $user = $this->user();

        app(PeriodicRewardService::class)->creditDue($user, Carbon::parse('2026-12-14 12:30:00'));

        $this->assertSame('0.00', (string) $user->fresh()->balance);
        $this->assertSame(0, PayoutLedger::count());
    }

    public function test_command_credits_a_single_user_idempotently(): void
    {
        Setting::set('periodic_bonus_daily_enabled', true);
        Setting::set('periodic_bonus_daily_amount', 30.00);

        $user = $this->user();

        $this->artisan('rewards:periodic', [
            '--user' => (string) $user->id,
            '--now'  => '2026-12-14 09:00:00',
        ])->assertExitCode(0);

        $this->assertSame('30.00', (string) $user->fresh()->balance);

        // Second run in the same day is a no-op.
        $this->artisan('rewards:periodic', [
            '--user' => (string) $user->id,
            '--now'  => '2026-12-14 18:00:00',
        ])->assertExitCode(0);

        $this->assertSame('30.00', (string) $user->fresh()->balance);
        $this->assertSame(1, PayoutLedger::count());
    }

    public function test_command_json_report_is_valid_and_reflects_no_activity(): void
    {
        $user = $this->user();

        $this->artisan('rewards:periodic', ['--user' => (string) $user->id, '--json' => true])
            ->expectsOutputToContain('checked_users');

        $this->assertSame('0.00', (string) $user->fresh()->balance);
    }
}