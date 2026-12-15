<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\MoneyMath;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * reconcile:ledger — OI-4 (§۲۳-۲۲)
 *
 * Reconciles the cache `users.balance` against the append-only source of
 * truth `payout_ledger` (decision D12). By design the balance is a
 * rebuildable cache; the ledger is the master record.
 *
 *   - report mode (default): lists every user whose `balance` deviates from
 *     `SUM(payout_ledger.amount)` beyond `--tolerance`. Exits non-zero when
 *     drift is found so cron can alert.
 *   - --fix mode: rebuilds each drifted user's balance from the ledger inside
 *     one transaction. Idempotent — running --fix twice is a no-op.
 *   - --json: machine-readable output (always valid JSON, exit code preserved).
 *
 * Only `ProcessReward` (credit) and `OrderRefundService` (reversal) write the
 * balance, and both write `payout_ledger.status = 'completed'`, so the ledger
 * sum (credits positive, reversals negative) is exactly the expected balance.
 */
class ReconcileLedger extends Command
{
    protected $signature = 'reconcile:ledger
        {--user= : Reconcile a single user by id or email (default: all users)}
        {--fix : Rebuild drifted balances from the ledger (default: report only)}
        {--tolerance=0.01 : Allowed |actual - expected| before a user is flagged}
        {--json : Emit a machine-readable JSON report}';

    protected $description = 'OI-4 / §۲۳-۲۲ — reconcile users.balance (cache) against payout_ledger (source of truth; D12)';

    public function handle(): int
    {
        $users = $this->resolveUsers();
        $tolerance = $this->normalizeTolerance();

        $report = $users
            ->map(fn (User $u) => $this->auditUser($u, $tolerance))
            ->values();

        $discrepancies = $report->filter(fn (array $r) => $r['discrepancy']);
        $fixed = 0;

        if ($discrepancies->isNotEmpty() && $this->option('fix')) {
            $fixed = DB::transaction(fn () => $this->fixUsers($report));
        }

        if ($this->option('json')) {
            $payload = [
                'checked_users' => $report->count(),
                'discrepancies' => $discrepancies->count(),
                'fixed' => $fixed,
                'tolerance' => $tolerance,
                'users' => $report->all(),
            ];
            $this->line(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        } elseif ($report->isEmpty()) {
            $this->info('هیچ کاربری برای مغایرت‌یابی یافت نشد.');
        } else {
            $this->table(
                ['کاربر', 'اعتبار (cache)', 'حقیقت (ledger)', 'اختلاف', 'مغایرت'],
                $report->map(fn (array $r) => [
                    $r['user'],
                    $r['actual_balance'],
                    $r['expected_balance'],
                    $r['delta'],
                    $r['discrepancy'] ? '❌' : '✓',
                ])->all(),
            );
            $this->newLine();
            $this->info(sprintf(
                'کاربر بررسی‌شده: %d — مغایرت: %d — اصلاح‌شده: %d',
                $report->count(),
                $discrepancies->count(),
                $fixed,
            ));
            if ($discrepancies->isNotEmpty() && ! $this->option('fix')) {
                $this->warn('برای اعمال اصلاح: php artisan reconcile:ledger --fix');
            }
        }

        return $discrepancies->isEmpty() ? self::SUCCESS : self::FAILURE;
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

    protected function normalizeTolerance(): string
    {
        $raw = (string) $this->option('tolerance');
        if ($raw === '' || ! is_numeric($raw)) {
            $raw = '0.01';
        }
        return MoneyMath::normalize($raw);
    }

    protected function auditUser(User $user, string $tolerance): array
    {
        $actual = (string) $user->balance;
        $expected = $this->expectedBalance($user->id);
        $delta = MoneyMath::sub($actual, $expected);
        $discrepancy = MoneyMath::compare($actual, MoneyMath::add($expected, $tolerance)) > 0
            || MoneyMath::compare($expected, MoneyMath::add($actual, $tolerance)) > 0;

        return [
            'user' => sprintf('#%d %s', $user->id, (string) $user->email),
            'user_id' => $user->id,
            'actual_balance' => $actual,
            'expected_balance' => $expected,
            'delta' => $delta,
            'discrepancy' => $discrepancy,
        ];
    }

    /**
     * Expected balance = SUM(payout_ledger.amount) for the user, all statuses.
     * Credits are positive rows; reversal rows are negative, so the net sum is
     * exactly what the two balance writers produced.
     */
    protected function expectedBalance(int $userId): string
    {
        $sum = \Illuminate\Support\Facades\DB::table('payout_ledger')
            ->where('user_id', $userId)
            ->sum('amount');

        return MoneyMath::normalize((string) $sum);
    }

    /**
     * Rebuild the drifted users' balances from the ledger (single transaction,
     * exact decimal math, idempotent). Returns the number of users fixed.
     */
    protected function fixUsers(\Illuminate\Support\Collection $report): int
    {
        $fixed = 0;
        foreach ($report as $r) {
            if (! $r['discrepancy']) {
                continue;
            }
            /** @var User|null $u */
            $u = User::whereKey($r['user_id'])->lockForUpdate()->first();
            if (! $u) {
                continue;
            }
            $expected = $this->expectedBalance((int) $u->id);
            if (MoneyMath::compare((string) $u->balance, $expected) === 0) {
                continue; // Already correct.
            }
            $u->forceFill(['balance' => $expected])->save();
            $fixed++;
        }

        return $fixed;
    }
}