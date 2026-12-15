<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * OI-10 — rate limiting across the v1 API group.
 *
 * The `/transfer` limiter (10/min → 429 on the 11th call) is covered by
 * TransferTest. Here we cover:
 *  - the `rewards` limiter on the rewards-triggering `/checkout` (30/min →
 *    429 on the 31st call), and
 *  - the group `api` backstop (1000/min) being wired onto the authenticated
 *    group without blocking normal traffic.
 *
 * The test cache is the in-memory `array` store and persists for the whole
 * process, so we flush it first to start each user's counter from zero.
 */
class RateLimitTest extends TestCase
{
    use RefreshDatabase;

    private function userWithToken(): array
    {
        $user = User::factory()->create([
            'email' => 'rl-'.uniqid().'@example.com',
            'balance' => 100000.00,
        ]);
        return ['Authorization' => 'Bearer '.$user->createToken('test')->plainTextToken];
    }

    public function test_rapid_checkouts_hit_the_rate_limit(): void
    {
        $headers = $this->userWithToken();
        Cache::flush();

        $status = null;
        for ($i = 0; $i < 31; $i++) {
            $status = $this->withHeaders($headers)->postJson('/api/v1/checkout', [])->status();
        }

        $this->assertSame(429, $status, 'the 31st rapid checkout must be rate-limited (30/min)');
    }

    public function test_group_backstop_allows_normal_traffic(): void
    {
        $headers = $this->userWithToken();
        Cache::flush();

        $statuses = [];
        for ($i = 0; $i < 5; $i++) {
            $statuses[] = $this->withHeaders($headers)->getJson('/api/v1/profile')->status();
        }

        $this->assertTrue(
            count(array_filter($statuses, fn ($s) => $s === 429)) === 0,
            'normal traffic well within the 1000/min backstop must not be throttled'
        );
    }
}