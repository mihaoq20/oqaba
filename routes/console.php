<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Scheduled Tasks — OI-4 / §۲۳-۲۲ (reconcile:ledger)
|--------------------------------------------------------------------------
|
| reconcile:ledger runs in REPORT-ONLY mode (default, no --fix) so a
| scheduled run never mutates a user's balance unattended. It exits non-zero
| when a user's `users.balance` (cache) drifts from `payout_ledger` (the
| source of truth, D12), which lets the scheduler log / an external monitor
| alert.
|
| --fix is intentionally NOT scheduled: rebuilding balances is a deliberate,
| human-approved operation (the cache should only ever be rebuilt after a
| verified investigation of the drift).
|
*/
Schedule::command('reconcile:ledger')
    ->dailyAt('03:00');

/*
|--------------------------------------------------------------------------
| Scheduled Tasks — OI-6 (rewards:periodic)
|--------------------------------------------------------------------------
|
| credits the periodic (daily/weekly/monthly) bonuses for all users. The
| service is idempotent per period (`periodic:{user}:{type}:{period_start}`),
| so a double-fire in the same period is a no-op and only a genuinely new
| period produces a fresh credit. No money moves unless an operator has
| enabled a schedule via `Setting` (periodic_bonus_{type}_enabled).
|
*/
Schedule::command('rewards:periodic')
    ->dailyAt('04:00');
