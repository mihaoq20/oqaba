<?php

namespace App\Services;

use App\Jobs\ProcessReward;
use App\Models\Setting;
use App\Models\User;
use App\Support\MoneyMath;
use Illuminate\Support\Carbon;

/**
 * OI-6 — periodic rewards (daily / weekly / monthly bonuses).
 *
 * These are the `daily_bonus` / `weekly_bonus` / `monthly_bonus` reward types
 * that previously existed only as a constant stub in `RewardEngineService`.
 * Each is a flat, settings-driven payout that a user may receive at most ONCE
 * per calendar period:
 *
 *   - daily   → once per calendar day
 *   - weekly  → once per ISO week (Mon–Sun)
 *   - monthly → once per calendar month
 *
 * Idempotency (master prompt §14 rule 13): the idempotency key is deterministic
 * for a (user, type, period) — `periodic:{user}:{type}:{period_start}` — so a
 * re-run in the same period, a queue retry or a scheduler double-fire resolves
 * to the same key and the `ProcessReward` ledger guard makes it a guaranteed
 * no-op. A new period yields a new key and a fresh credit.
 *
 * Cap (سقف, §۲۳-۱۸): the paid amount is clamped to `periodic_bonus_{type}_cap`
 * when that ceiling is configured, guarding against a mis-set amount.
 *
 * Every value is read from `Setting` (feature flag + amount + optional cap),
 * so the three schedules are fully independent and runtime-configurable.
 */
class PeriodicRewardService
{
    /**
     * The supported periodic bonus periods.
     *
     * @var array<int, string>
     */
    public const TYPES = ['daily', 'weekly', 'monthly'];

    /**
     * Credit every periodic bonus that is due for the user at the given moment.
     *
     * This is idempotent within a period (see the class docblock), so it is safe
     * to invoke from the scheduler any number of times. It delegates the actual
     * balance mutation to {@see ProcessReward}, which enforces the idempotency
     * guard and the append-only ledger write.
     *
     * @return array{credited: string, dispatched: int, types: array<string, string>}
     *         `credited` is the sum requested to be paid (informational); the
     *         authoritative effect is in `payout_ledger` / `users.balance`.
     */
    public function creditDue(User $user, ?Carbon $now = null): array
    {
        $now ??= Carbon::now();

        $credited = '0.00';
        $dispatched = 0;
        $types = [];

        foreach (self::TYPES as $type) {
            if (! $this->isEnabled($type)) {
                continue;
            }

            $amount = $this->baseAmount($type);
            if (MoneyMath::compare($amount, '0') <= 0) {
                continue;
            }

            // Cap clamp (سقف): never pay more than the configured ceiling.
            $cap = $this->cap($type);
            $payable = ($cap !== null && MoneyMath::compare($amount, $cap) > 0) ? $cap : $amount;
            if (MoneyMath::compare($payable, '0') <= 0) {
                continue;
            }

            $rewardType = $type.'_bonus'; // daily_bonus | weekly_bonus | monthly_bonus
            $period = $this->periodStart($type, $now);
            $key = $this->idempotencyKey($user->id, $rewardType, $period);
            $description = sprintf('پاداش دوره‌ای (%s) %s', $type, $period);

            ProcessReward::dispatch($user->id, null, $rewardType, $payable, $description, $key);

            $credited = MoneyMath::add($credited, $payable);
            $dispatched++;
            $types[$rewardType] = $payable;
        }

        return ['credited' => $credited, 'dispatched' => $dispatched, 'types' => $types];
    }

    /**
     * The deterministic idempotency key for a (user, reward-type, period).
     *
     * Format (roadmap OI-6): `periodic:{user}:{type}:{period_start}`.
     */
    public function idempotencyKey(int $userId, string $rewardType, string $periodStart): string
    {
        return sprintf('periodic:%d:%s:%s', $userId, $rewardType, $periodStart);
    }

    /**
     * The stable anchor string identifying the period a bonus falls into.
     *
     *   daily   → `YYYY-MM-DD`  (start of day)
     *   weekly  → `YYYY-MM-DD`  (start of ISO week)
     *   monthly → `YYYY-MM`     (start of month)
     */
    public function periodStart(string $type, Carbon $now): string
    {
        return match ($type) {
            'daily'   => $now->startOfDay()->toDateString(),
            'weekly'  => $now->startOfWeek()->toDateString(),
            'monthly' => $now->startOfMonth()->format('Y-m'),
            default   => throw new \InvalidArgumentException("Unknown periodic reward type: {$type}"),
        };
    }

    /**
     * Whether a periodic bonus is enabled (`periodic_bonus_{type}_enabled`).
     */
    protected function isEnabled(string $type): bool
    {
        $raw = Setting::get('periodic_bonus_'.$type.'_enabled', false);

        if (is_bool($raw)) {
            return $raw;
        }

        return in_array((string) $raw, ['1', 'true', 'yes', 'on'], true);
    }

    /**
     * The configured flat bonus amount (0.00 when unset).
     */
    protected function baseAmount(string $type): string
    {
        return MoneyMath::normalize(Setting::get('periodic_bonus_'.$type.'_amount', 0));
    }

    /**
     * The optional per-period cap, or null when not configured.
     */
    protected function cap(string $type): ?string
    {
        $raw = Setting::get('periodic_bonus_'.$type.'_cap', null);

        if ($raw === null || $raw === '') {
            return null;
        }

        $cap = MoneyMath::normalize($raw);

        return MoneyMath::compare($cap, '0') > 0 ? $cap : null;
    }
}