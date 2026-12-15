<?php

namespace App\Console\Commands;

use App\Models\Setting;
use App\Models\User;
use App\Services\PeriodicRewardService;
use App\Support\MoneyMath;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * rewards:periodic — OI-6 (periodic rewards: daily/weekly/monthly bonuses).
 *
 * Credits every periodic bonus that is due for each user, through
 * {@see PeriodicRewardService}. The service is idempotent per period (a
 * deterministic `periodic:{user}:{type}:{period_start}` key), so this command
 * is safe to schedule any number of times a day — re-runs in the same period
 * are no-ops, and a new period simply yields a fresh credit.
 *
 * Usage:
 *   php artisan rewards:periodic            # all users
 *   php artisan rewards:periodic --user=5   # a single user
 *   php artisan rewards:periodic --json     # machine-readable summary
 *
 * Amounts, feature flags and caps all come from `Setting`
 * (periodic_bonus_{daily,weekly,monthly}_{enabled,amount,cap}); nothing is
 * paid unless an operator has explicitly enabled a schedule.
 */
class PeriodicRewards extends Command
{
    protected $signature = 'rewards:periodic
        {--user= : Credit a single user by id or email (default: all users)}
        {--now= : Evaluate "now" at this timestamp (e.g. 2026-12-14 00:00) — testing/backfill}
        {--json : Emit a machine-readable JSON summary}';

    protected $description = 'OI-6 — credit due periodic rewards (daily/weekly/monthly) with per-period idempotency and caps';

    public function handle(): int
    {
        $service = app(PeriodicRewardService::class);
        $now = $this->resolveNow();
        $users = $this->resolveUsers();

        $totalCredited = '0.00';
        $totalDispatched = 0;
        $rows = [];

        foreach ($users as $user) {
            $result = $service->creditDue($user, $now);
            $totalCredited = MoneyMath::add($totalCredited, $result['credited']);
            $totalDispatched += $result['dispatched'];

            $rows[] = [
                'user' => sprintf('#%d %s', $user->id, (string) $user->email),
                'user_id' => $user->id,
                'credited' => $result['credited'],
                'types' => $result['types'],
            ];
        }

        if ($this->option('json')) {
            $payload = [
                'checked_users' => count($rows),
                'total_dispatched' => $totalDispatched,
                'total_credits' => $totalCredited,
                'currency' => (string) Setting::get('currency', 'IRR'),
                'users' => $rows,
            ];
            $this->line(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

            return self::SUCCESS;
        }

        if ($rows === []) {
            $this->info('هیچ کاربری برای اعتباریابی پاداش دوره‌ای یافت نشد.');

            return self::SUCCESS;
        }

        $this->info(sprintf(
            'کاربر بررسی‌شده: %d — اعتباریافته‌ی دوره‌ای: %s %s — رکورد ارجاع‌شده: %d',
            count($rows),
            $totalCredited,
            (string) Setting::get('currency', 'IRR'),
            $totalDispatched,
        ));

        return self::SUCCESS;
    }

    protected function resolveNow(): Carbon
    {
        $raw = $this->option('now');

        if ($raw !== null && $raw !== '') {
            return Carbon::parse($raw);
        }

        return Carbon::now();
    }

    protected function resolveUsers(): \Illuminate\Support\Collection
    {
        $user = $this->option('user');
        $query = User::query();

        if ($user !== null && $user !== '') {
            if (is_numeric($user)) {
                $query->whereKey((int) $user);
            } else {
                $query->where('email', $user);
            }
        }

        return $query->orderBy('id')->get();
    }
}