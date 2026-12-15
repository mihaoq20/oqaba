# OPEN_ISSUES — موارد باز (OQABA)

هر مورد با وضعیت §۷ ماسترپرامپت. به‌روزرسانی: ۱۴۰۵/۰۹/۲۲.

## بحرانی / مالی (اولویت ۱)

| # | موضوع | وضعیت | توضیح |
|---|---|---|---|
| OI-1 | سقف پاداش و کفایت بودجه (§۲۳-۱۸/۱۹) | ✅ IMPLEMENTED | `RewardEngineService::creditCapped` — سقفِ پرداختِ هر سفارش ≤ `final_amount` (پیش‌فرض ۱۰۰٪، قابل‌تغییر با `max_reward_percent_of_order`)؛ پرداخت clamp می‌شود + log. تست: `test_per_order_payout_cannot_exceed_volume_cap` |
| OI-2 | ضدتقلب: خودخرید و حساب وابسته (§۲۳-۱۲/۱۳، §۱۸) | ✅ IMPLEMENTED | `FraudCheckService` + ستون‌های `orders.suspicious`/`orders.fraud_reasons` — تشخیص خودخرید و اشتراک‌هویت (phone/email) در upline؛ suppression + flag قبل از هر credit. تست: `RewardEngineSafetyTest::test_self_referral_is_flagged_suspicious_and_credits_nothing` |
| OI-3 | نسخه‌داری نرخ با تاریخ اثر (§۱۴-۹) | ✅ IMPLEMENTED | `RateVersion` model + `RateResolverService` (priority: active version → legacy settings → default) + `RateVersionController` (admin CRUD). `rule_version` stamp در `payout_ledger`. تست: `RewardEngineSafetyTest` (۲ تست OI-3) |
| OI-4 | مغایرت دفترکل (§۲۳-۲۲) | ✅ IMPLEMENTED | `php artisan reconcile:ledger` — مقایسه‌ی `users.balance` (cache) با مجموع `payout_ledger` (منبعِ حقیقت؛ D12)؛ `--fix` (ایدمپوتان)، `--user`، `--tolerance`، `--json`؛ exit 0/1 برای cron. **سکولِ روزانه** (report-only، بدون `--fix`) در `routes/console.php` ساعت ۰۳:۰۰. تست: `tests/Feature/ReconcileLedgerTest.php` (۷ تست) |

## بازنشانی / معماری (اولویت ۲)

| # | موضوع | وضعیت | توضیح |
|---|---|---|---|
| OI-5 | ۹ ساختار شبکه‌ای دیگر (§۱۲) | ✅ IMPLEMENTED | `network_structures` table + `NetworkStructure` model + `NetworkStructureSeeder` (۱۰ ساختار). `NetworkStructureInterface` contract. `StructureResolverService` (resolve فعال). `BinaryTreeService` implements interface + `volumeBonuses()`. Skeletons (zero-rate): `UnilevelService`, `ThreeTierService`, `MatrixService`, `XplanService`, `GenealogyService`, `HybridService`, `DoubleBinaryService`, `CyclicalService`, `StarService`. `RewardEngineService` delegates to resolved structure. تست: `tests/Feature/NetworkStructureTest.php` (۱۸ تست) |
| OI-6 | پاداش‌های دوره‌ای (daily/weekly/monthly) | ✅ IMPLEMENTED | `PeriodicRewardService` + `PeriodicRewards` command (`php artisan rewards:periodic`). Sweep idempotent با lock + unique. تست: `tests/Feature/PeriodicRewardTest.php` (۷ تست) |
| OI-7 | انتقال کیف‌پول کاربر‌به-کاربر (§۲۳-۲۱، §۱۴-۱۷) | ✅ IMPLEMENTED | `TransferController` + `TransferService` — انتقال ledger-backed: قفلِ `lockForUpdate` (ترتیبِ id) برای serialize، guard سقفِ موجودی (negative-guard)، و idempotency مشترکِ debit/credit با composite unique `payout_ledger_idempotency_reward_unique` (مهاجرت `2026_12_13_000003`) + rate-limit `throttle:transfer` (OI-10). تست: `tests/Feature/TransferTest.php` (۵ تست سبز) |
| OI-8 | Queue/Redis واقعی | ✅ IMPLEMENTED | `ProcessReward` implements `ShouldBeUnique` (uniqueId = idempotencyKey, uniqueFor=30s) + `lockForUpdate` row lock. Race-condition tests: `ConcurrentRewardTest` (6 tests) — duplicate credit no-op, transfer overdraw guard, replay idempotency, ShouldBeUnique contract. Real Redis worker needed in production; `sync` driver in dev/test. |
| OI-9 | مهاجرت DB از SQLite | BLOCKED | §۱۱: «مهاجرت نیازمند بررسی است» — بدون تصمیم مالک |

## امنیتی (اولویت ۲)

| # | موضوع | وضعیت | توضیح |
|---|---|---|---|
| OI-10 | Rate limiting API | ✅ IMPLEMENTED | ۳ limiter: `auth` (5/min), `transfer` (10/min), `rewards` (30/min) + group `api` (1000/min). تست: `RateLimitTest` (۲ تست) + `TransferTest` (transfer limiter) |
| OI-11 | تست نفوذ / وابستگی‌ها | ✅ IMPLEMENTED | `SecurityHeadersMiddleware` (X-Content-Type-Options, X-Frame-Options, Referrer-Policy, Permissions-Policy, X-XSS-Protection, HSTS در production) + `composer audit` script + **audit log** (فاز ۱۰: `audit_logs` table + `UserObserver` + `AuditLog::log()` helper + `config/cors.php`) + **فاز ۱۱: audit رویدادهای مالی** (`transfer.completed`/`transfer.replayed` در `TransferService`، `rate.created`/`rate.updated`/`rate.deactivated` در `RateVersionController`) + **مرورِ admin** (`GET /admin/audit-logs` — فیلتر action/actor/subject/بازه‌ی تاریخ + pagination). تست: `SecurityHeadersTest` (۳) + `AuditLogTest` (۱۰) + `AuditLogFinancialTest` (۶) + `AuditLogAdminBrowseTest` (۹) |
| OI-12 | PWA / موبایل | NOT_IMPLEMENTED | roadmap §۱۱ |

## تصمیمات مالک (BLOCKED — پیشرفت روی آن‌ها متوقف)

| # | موضوع | وضعیت |
|---|---|---|
| OI-13 | نرخ‌های پاداش مصوب (§۱۳.۱) | OWNER_DECISION_REQUIRED |
| OI-14 | درگاه پرداخت واقعی / USDT (§۱۴-۱۸) | BLOCKED |
| OI-15 | Git/CI | ✅ IMPLEMENTED (محلّی) + ⏳ REMOTE | مخزنِ git (۳ commit)، `.gitignore` سخت‌گیرانه، **`.github/workflows/ci.yml`** (GitHub Actions: PHP 8.3 + bcmath + SQLite، `composer audit` + `php artisan test`) — **باقی‌مانده: remote روی GitHub (تصمیمِ مالک)**؛ CI لینوکس = راه‌حلِ OI-18 |

## بازمحور / تمیزی (اولویت ۳ — غیرمالی، بدون اثر عملکردی)

| # | موضوع | وضعیت | توضیح |
|---|---|---|---|
| OI-16 | ناهماهنگی ابعاد `payout_ledger.amount` (14,2) با بقیه (15,2) | ✅ IMPLEMENTED | مهاجرت `2026_12_13_000004` — روی SQLite سبز (test suite 237/237). MySQL `MODIFY` در dev انجام نشده (OI-18: کرش Windows/InnoDB — `migrate:fresh` در ویندوز fail). |
| OI-17 | کامنت‌های فرسوده `rewards.type` و `rewards.status` | ✅ IMPLEMENTED | مهاجرت `2026_12_13_000004` شامل بازنگری کامنت‌ها؛ SQLite OK. MySQL در dev انجام نشده. |

## پایداری تست (ناپایداریِ نادر و پیشین)

| # | موضوع | وضعیت | شواهد |
|---|---|---|---|
| OI-18 | **کرشِ native (segfault) PHP/CLI** تحت بارِ کاملِ سوت — **ناکامِ منطقی نیست** | OPEN (ریشه‌یابی در CI/لینوکس) | **شواهدِ دقیقِ این جلسه:** (۱) خروجی‌های کرش = `0xC0000005` (Access Violation) و یک‌بار `0xC000000D` (invalid instruction) → کرشِ native، نه خطای تست. (۲) **هر دو بیلد** `8.3.36` (۵ از ۶ کرش) و `8.3.33` (۳ از ۴ سبز) → **نسخه‌ای نیست**. (۳) **تک‌فایل سبز**: `MoneyMathTest` انفرادی ۱۰/۱۰ → وابسته‌ی بارِ کاملِ ۱۷۶‌تستی. (۴) `phpunit.xml` از `:memory:` + `array` + `sync` استفاده می‌کند → **مسئله‌ی فایل-I/O نیست** (قفل Dropbox/Defender رد شد). (۵) **`--process-isolation` حلش نمی‌کند** (برخلاف توصیه رایج): ۴ کرشِ «child process ended unexpectedly» + ۱۳× کندتر (۶۶s vs 5s) → توصیه نمی‌شود. (۶) ~۳۹GB RAM آزاد → OOM نیست. **نتیجه:** کرش native PHP/CLI (احتمالاً C-extension) که فقط تحت بارِ کامل و روی ویندوز به‌صورت تصادفی رخ می‌دهد. **راه‌حل قطعی: CI روی لینوکس.** تا آن‌گاه: re-run تا سبز (سوت از نظر منطقی سبز است: ۱۷۶/۱۷۶ با ۴۹۵ assertion در اجراهای موفق) |


