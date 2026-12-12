# گزارش پایانی فاز ۱ — هسته‌ی ایمنی مالی (Financial-Safety Core)

**تاریخ:** ۱۴۰۵/۰۹/۲۱ — **وضعیت:** ✅ تکمیل‌شده
**نتیجه‌ی کل سوت:** `147/147 passed · 409 assertions · 0 failures` (هدف: حداقل ۱۳۰ تست سبز)

| سوت تست | نتیجه |
|---|---|
| `tests/Unit/MoneyMathTest.php` | ✅ ۱۰/۱۰ |
| `tests/Feature/RefundServiceTest.php` | ✅ ۱۰/۱۰ |
| `tests/Feature/FinancialSafetyTest.php` | ✅ ۱۸/۱۸ |
| بقیه‌ی سوت (تست‌های موجود) | ✅ ۱۰۹/۱۰۹ — بدون رجسشن |

## ۱) باگ‌های تولیدی یافت‌شده و رفع‌شده (۵ مورد)

### باگ ۱ — از‌دست‌رفتن کسری (Lost-Absorption) — `app/Services/OrderRefundService.php`

مخارج roundoff در توزیع pro-rata بازپرداخت محو می‌شد؛ حالا دقیقاً به بزرگ‌ترین خط تعلق می‌گیرد:

```php
// پیش از اصلاح: کپی به‌ارزش (value-copy) → خط اصلی دست‌نخورده می‌ماند
$lines[0] = ['payout' => $lines[0]['payout'],
             'amount'  => MoneyMath::add($lines[0]['amount'], $diff), ...];

// پس از اصلاح: تغییر in-place روی همان خط
$lines[0]['amount'] = MoneyMath::compare($adjusted, $lines[0]['cap']) > 0
    ? $lines[0]['cap']
    : (MoneyMath::compare($adjusted, '0') > 0 ? $adjusted : '0');
```

### باگ ۲ — درِ وضعیت (Status Gate) — خط ۳۷

```php
- if ($order->payment_status !== 'paid') {
+ if (! in_array($order->payment_status, ['paid', 'partially_refunded'], true)) {
      throw new RuntimeException('سفارش در وضعیت پرداخت‌شده نیست؛ بازپرداخت ممکن نیست.');
  }
```

بازپرداختِ **دوباره‌ی**ِ سفارشِ `partially_refunded` (refund دوم) با ۵۰۰ خطا می‌افتاد.

### باگ ۳ — گارد ای‌دی‌مپوتنتسی — خط ۶۹

```php
- if (PayoutLedger::where('idempotency_key', $idempotencyKey)->exists()) {
+ if (PayoutLedger::where('idempotency_key', 'like', $idempotencyKey . '%')->exists()) {
```

کلهای معکوسِ فرزند (`…:rev:123`) با `=` دیده نمی‌شدند → **بازپرداخت تکراری = اعتبار دوباره‌ی واقعی** (سوراخ مالی).

### باگ ۴ — سقف معکوس (Reversal Cap) — خط ۹۶ (ریشه‌ی اصلی دو تست شکست‌خورده)

```php
- $cap = MoneyMath::sub((string) $payout->amount, $reversedBySource[$payout->id] ?? '0');
+ $cap = MoneyMath::add((string) $payout->amount, $reversedBySource[$payout->id] ?? '0');
```

`$reversedBySource` جمعِ **منفی** است؛ `sub` از جمعِ منفی یعنی **جمع** → سقف بیش‌ازحد بزرگ →
**بازپرداخت بیش‌از-مبلغ (over-refund) ممکن بود.** با `add` سقف به‌درستی «اعتبار − معکوس‌شده» می‌شود.

### باگ ۵ — گارد append-onlyِ `Reward` خاموش بود — `app/Models/Reward.php`

```php
+ use RuntimeException;   // ← بدون این import، PHP کلاس App\Models\RuntimeException را می‌جست
                           //   و به‌جای استثنای معنادار، «Class not found» پرت می‌شد
```

### باگ ۶ (پنهان) — ستون خیالی `name` در `SettingSeeder`

`Setting` فقط `key`/`value` دارد (مهاجرت `settings` ستون `name` ندارد).
`firstOrCreate(['key' => …, 'name' => …])` هر `php artisan db:seed` واقعی را با QueryException کرش می‌داد.
ستون حذف شد؛ تست‌ها چون `RefreshDatabase` بدون seeder اجرا می‌شدند هرگز آن را نمی‌دیدند.

## ۲) پوشش تست‌ها بر اساس سوناریوی §۲۳

| سوناریو / قاعده | تست (File) | نتیجه |
|---|---|---|
| §۲۳-۳ بازپرداخت کامل = معکوسِ دقیقِ همه‌ی اعتبارها | `test_full_refund_creates_exact_reversal_and_decrements_balance` (RefundService) | ✅ |
| §۲۳-۴ دو بازپرداخت جزئیِ جمع‌شونده تا سقف کامل | `test_two_partial_refunds_summing_to_full_end_refunded` | ✅ |
| §۲۳-۵ replay سفارشِ کاملاً بازپرداخت‌شده → no-op | `test_replaying_a_fully_refunded_order_is_a_noop` | ✅ |
| کِلّه‌ی تکراری (duplicate key) جلوی معکوسِ دوم را می‌گیرد | `test_duplicate_idempotency_key_blocks_second_reversal` | ✅ |
| بازپرداخت بیش‌از-مبلغ به سقفِ پرداخت‌شده محدود می‌شود | `test_over_refund_is_capped_at_paid_amount` | ✅ |
| بازپرداختِ روی سفارشِ پرداخت‌نشده رد می‌شود / مبلغ صفر no-op است | `test_refund_on_unpaid_order_is_rejected`، `test_zero_amount_refund_is_a_noop` | ✅ |
| معکوسِ pro-rata در چند اعتبار + عدمِ فراتر-رفتن از اعتبار | `test_pro_rata_reversal_split_across_multiple_payouts`، `test_repeated_partials_cannot_reverse_more_than_credited` | ✅ |
| سطرهای اعتبارِ اصلی هرگز توسط بازپرداخت تغییر نمی‌کنند | `test_original_credit_rows_are_never_mutated_by_refund` | ✅ |
| ای‌دی‌مپوتنتسی credit (کلهای صریح/تعیین‌شونده) | `test_duplicate_dispatch…`، `test_deterministic_key…`، `test_database_unique_index…` (FinancialSafety) | ✅ |
| اعتبارِ منفی/صفر رد می‌شود | `test_negative_amount_is_ignored`، `test_zero_amount_creates_no_ledger_row` | ✅ |
| ledger append-only (update/delete → throw) | `test_ledger_update_throws`، `test_ledger_delete_throws`، `test_reward_update_and_delete_throw` | ✅ |
| چرخه‌ی A→B→A در `upline` / `addVolume` / `findSlot` | `test_*_cycle_a_b_a`، `test_find_slot_throws_on_cycle…` | ✅ |
| سقف عمق ۱۰ (`MAX_DEPTH`) | `test_upline_is_capped_at_max_depth_of_10` | ✅ |
| چندهویه (primary + pivot) و ۴۰۳/redirect | `test_primary_role_grants_access`، `test_pivot_role…`، `test_user_without_required_role_gets_403`، `test_guest_is_redirected_to_login`، `test_has_any_role_accepts_array_of_roles` | ✅ |
| حسابِ دقیقِ اعشاری (MoneyMath) | ۱۰ تست `MoneyMathTest` (round، borrow، round-trip `div`، …) | ✅ |

## ۳) چک‌لیست مقررات §۱۴ / §۱۷

- ✅ **§۱۴-۸** (idempotency): کلهای یکتا + index یکتا + guard `LIKE` — replay تضمین‌شده no-op
- ✅ **§۱۴-۱۲** (append-only ledger): رویدادهای معکوس جایگزینِ ویرایش؛ گاردهای `updating/deleting` در `PayoutLedger` و `Reward` (باگ import رفع شد)
- ✅ **§۱۴-۱۳** (atomicity): کلِ `applyRefund` داخل `DB::transaction`
- ✅ **§۱۷** (محاسبات دقیق): همه‌ی جمع‌ها از `MoneyMath` — بدون float خام؛ سقف معکوس با `add` اصلاح شد
- ✅ **§۲۳ cycle-safe**: guardِ visited-set + `MAX_DEPTH = ۱۰` در `upline`/`addVolume`/`findSlot`/`levelOf`
- ✅ **§۱۰/§۱۷ multi-role**: `RoleMiddleware` = primary ∪ pivot؛ ۴۰۳ برای بدون-دسترسی، redirect برای مهمان

## ۴) فایل‌های تغییرکرده

| فایل | تغییر |
|---|---|
| `app/Services/OrderRefundService.php` | ۴ باگ (۱–۴) |
| `app/Models/Reward.php` | ۱ import |
| `database/seeders/SettingSeeder.php` | ۱ ستون خیالی |
| `tests/Unit/MoneyMathTest.php` | جدید (۱۰ تست) |
| `tests/Feature/RefundServiceTest.php` | جدید (۱۰ تست) |
| `tests/Feature/FinancialSafetyTest.php` | جدید (۱۸ تست) |
| `scratch_debug.php` | حذف‌شده ✅ |

## ۵) نحوه‌ی اجرای مجدد

```powershell
& 'C:\laragon\bin\php\php-8.3.36-Win32-vs16-x64\php.exe' artisan test
```

