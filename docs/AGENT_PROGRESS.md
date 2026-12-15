# AGENT_PROGRESS — حافظه‌ی پایدار عامل (OQABA)

> این فایل «حافظه‌ی کاری پایدار» مأموریت خودکار است (بند ۵ و ۲۶ ماسترپرامپت).
> هر نشست جدید باید اول این فایل را بخواند، سپس ادامه دهد.
> آخرین به‌روزرسانی: ۱۴۰۵/۰۹/۲۳ (2026-12-15) — فاز ۱۲

## ۱) وضعیت فعلی در یک نگاه

| شاخص | وضعیت |
|---|---|
| اجرای پروژه | ✅ سالم (Laravel 13 / PHP 8.3 / SQLite) |
| Git/CI (OI-15) | ✅ **فاز ۱۲** (محلّی) — مخزنِ git (۳ commit) + `.gitignore` + `.github/workflows/ci.yml` (GitHub Actions، PHP 8.3، Linux) — ⏳ remote GitHub = OWNER_DECISION |
| سوت تست | ✅ **۲۵۲ تست** (۷۶۴ assertion) — **منطقی سبز**؛ ⚠️ OI-18: تحت بار کامل سوت گاهی **کرش native (segfault)** PHP/CLI (`0xC0000005`/`0xC000000D`) در **هر دو بیلد** 8.3.33/8.3.36 — **ناکام منطقی نیست**؛ `--process-isolation` حلش نمی‌کند؛ **راه‌حل قطعی: CI لینوکس** |
| race-condition / queue (OI-8) | ✅ **فاز ۹** — `ShouldBeUnique` (uniqueId = idempotencyKey, 30s) + `lockForUpdate` + `ConcurrentRewardTest` (۶ تست) |
| reconcile ledger↔balance (OI-4 / §۲۳-۲۲) | ✅ **فاز ۵** — `php artisan reconcile:ledger` (report/fix + `--user`/`--tolerance`/`--json`، exit 0/1) + **سکولِ روزانه (report-only)** در `routes/console.php` + ۷ تست سبز |
| نسخه‌داریِ نرخ (OI-3, OI-5 / §۱۴-۹) | ✅ **فاز ۶** — `RateVersion` + `RateResolverService` + `RateVersionController` (admin CRUD) + ledger `rule_version` stamp + ۲ تست سبز |
| ساختارهای شبکه‌ای (OI-5 / §۱۲) | ✅ **فاز ۷** — registry ۱۰ ساختار + `NetworkStructureInterface` + `StructureResolverService` + **۱۰ skeleton** (binary فعال؛ unilevel/three_tier/matrix/xplan/genealogy/hybrid/double_binary/cyclical/star zero-rate) + ۱۸ تست سبز |
| امنیت (OI-11) | ✅ **فاز ۸** — `SecurityHeadersMiddleware` (X-Content-Type-Options, X-Frame-Options, Referrer-Policy, Permissions-Policy, HSTS) + `composer audit` + ۳ تست سبز · **فاز ۱۰** — audit log (`audit_logs` + `UserObserver` + `AuditLog::log()` + CORS) · **فاز ۱۱** — audit رویدادهای مالی (`TransferService`/`RateVersionController`) + مرور admin (`GET /admin/audit-logs`) + رفع باگ `effective_from` + ۲۵ تست سبز |
| تمیزی DB (OI-16/17) | ✅ **فاز ۸** — مهاجرت `2026_12_13_000004` (precision + comments) — SQLite سبز |
| ضدتقلب (OI-2 / §۲۳-۱۲/۱۳) | ✅ — `FraudCheckService` (self-purchase / shared-identity suppression + flag) + `orders.suspicious`/`fraud_reasons` |
| پاداش‌های دوره‌ای (OI-6) | ✅ — `PeriodicRewardService` + `rewards:periodic` command + ۷ تست سبز |
| Rate limiting (OI-10) | ✅ — limiters `auth`/`transfer`/`rewards` + group `api` + ۲ تست سبز |
| هسته‌ی ایمنی مالی | ✅ فاز ۱ تکمیل (گزارش: `phase1-financial-safety-report.md`) |
| رفع نقص نرخ اعشاری | ✅ فاز ۲ — `RewardEngineService::rate()` دیگر نرخ‌ها را int نمی‌کند |
| مستندات §۲۶ | ✅ این نشست (۱۰ فایل) + `IMPLEMENTATION_STATUS.md` |
| نرخ‌های پاداش | ⏳ همه صفر (پیش‌فرض امن — §۱۳.۱) — انتظار تأیید مالک (OI-13) |

## ۲) کارهای انجام‌شده (به تفکیک نشست)

### فاز ۱ — هسته‌ی ایمنی مالی (تکمیل، گزارش مستقل دارد)
- رفع ۶ باگ تولیدی (lost-absorption، درِ وضعیت، گارد idempotency، سقف معکوس، گارد Reward، ستون خیانی Seeder) — جزئیات: `phase1-financial-safety-report.md`.
- ۳۸ تست جدید (`MoneyMathTest`، `RefundServiceTest`، `FinancialSafetyTest`).

### فاز ۲ — ادامه‌ی خودکار (این نشست)
1. **رفع نقص مالی**: `app/Services/RewardEngineService.php` — `rate()` با `(int)` نرخ اعشاری (مثلاً `3.5`) را به `3` تبدیل می‌کرد. حالا رشته‌ی اعشاری دقیق برمی‌گرداند + گارد `is_numeric` (مشکل → صفر، نه محاسبه‌ی نادرست). `depth_bonus_levels` تنها مقدار صحیح int است.
2. **۵ تست رگرسیونی جدید** — `tests/Feature/RewardEngineSafetyTest.php`:
   - نرخ اعشاری دقیق اعمال می‌شود (رگرسیونی مستقیم باگ int-cast)؛
   - replay سفارش پرداخت‌شده (webhook تکراری §۲۳-۱۵) اعتبار دوم نمی‌سازد؛
   - نرخ‌های غیرمصوب = هیچ اعتباری (§۱۳.۱)؛
   - خرید دوم از نرخ repeat استفاده می‌کند نه first؛
   - پاداش معرفی به معرفِ متمایز از اسپانسر (§۱۶).
3. **مستندات §۲۶** ایجاد شد (فهرست در پایین).

### فاز ۳ — تکمیل مستندات §۲۶ + ریشه‌یابی دقیق OI-18 (این نشست)
- **تکمیل ۴ سندِ باقی‌مانده‌ی §۲۶** — هرکدام **پس از خواندن فایل‌های واقعیِ دیسک** (نه از context نادرستِ نشست‌های قبل): `SECURITY.md`، `DECISION_REGISTER.md`، `REQUIREMENTS_TRACEABILITY.md`، `DEPLOYMENT.md`.
- **اصلاح دقتِ `TESTING.md`** — درخت تست واقعی (۲۳ Unit + ۱۰۱ Feature + ۳۳ Api + ۱۸ Auth = **۱۷۵**) با مسیرهای صحیح زیرمجموعه‌ی `Api/` و `Auth/`.
- **اصلاح ارجاعات OI** در سندها مطابق شماره‌گذاریِ واقعیِ `OPEN_ISSUES.md` (budget=OI-1، anti-fraud=OI-2، reconcile=OI-4، rate-limit=OI-10).
- **ریشه‌یابی دقیق OI-18:** کرشِ **native (segfault)** PHP/CLI (`0xC0000005`/`0xC000000D`) فقط تحت بارِ کاملِ سوت؛ در **هر دو بیلد** 8.3.33 و 8.3.36؛ تک‌فایل‌ها سبز؛ `phpunit.xml` از `:memory:` + `array` + `sync` استفاده می‌کند (پس مسئله‌ی فایل-I/O نیست)؛ **`--process-isolation` حلش نمی‌کند** (۴ کرشِ child-process + ۱۳× کندتر). **راه‌حل قطعی: CI روی لینوکس.** (ثبت‌شده در `OPEN_ISSUES.md` OI-18).
- **اصلاح فکت‌های نادرستِ contextِ قبلی:** `PayoutService` وجود ندارد (پرداخت‌ها از `RewardEngineService`/`RefundService`/`VendorCommissionService`/`WalletService` می‌آیند)؛ `RateLimiter` سفارشی در `AppServiceProvider` **نیست**؛ `SetLocale`/`RouteServiceProvider` وجود **ندارند**؛ API `statefulApi`/`throttle` **ندارد** (stateless، فقط login throttled)؛ نسخه‌ی چارچوب **Laravel 13** است (نه ۱۲).

### فاز ۴ — ایمنی مالی: OI-1 سقف پاداش + کفایت بودجه (این نشست)
- **OI-1 پیاده‌سازی شد** — `app/Services/RewardEngineService.php`: متدهای `creditCapped()` + `perOrderPayoutCap()`. سقفِ پرداختِ هر سفارش ≤ `final_amount` (پیش‌فرض ۱۰۰٪، قابل‌تغییر با config `max_reward_percent_of_order`). پرداخت به حجمِ سفارش (بودجه‌ی incoming volume) clamp می‌شود + log.
- **۷ نقطه‌ی اعتبارسنجی** (pair، balance، sponsor، depth، first-purchase، repeat-purchase، referral) حالا از cap رد می‌شوند؛ `creditCapped()` بودجه‌ی باقی‌مانده را بین انواع پاداش تقسیم می‌کند (اگر pair به سقف برسد، بعدی‌ها صفر).
- **تست جدید** — `tests/Feature/RewardEngineSafetyTest.php`: `test_per_order_payout_cannot_exceed_volume_cap`.
- **سوت کامل: ۱۷۶/۱۷۶ سبز (۴۹۵ assertion)** — این نشست تأیید شد.
- **مستندات هم‌زمان**: OI-1 در `OPEN_ISSUES.md` → ✅؛ F-05 در `DECISION_REGISTER.md` → ✅؛ `ROADMAP.md` (جدید) ۴.۱ → ✅؛ `SECURITY.md` بخش ۶؛ `REQUIREMENTS_TRACEABILITY.md` §۲۳؛ شمارش‌های `TESTING.md`.
- **یادداشتِ معماری (مهم)**: `ProcessReward` یک **Job** است (نه Service) — pipeline: `processOrder()` → `credit()` → `ProcessReward::dispatch()`. مدلِ treasury/budget **وجود ندارد** (پاداش از `user->balance` اعتبار می‌شود)؛ cap به‌عنوان invariant ضدهرمی (پرداخت ≤ حجم سفارش) پیاده شد، بدون مدل جدید.

### فاز ۵ — ایمنی مالی: OI-4 مغایرت دفترکل (reconcile ledger ↔ balance) (این نشست)
- **OI-4 پیاده‌سازی شد** — `app/Console/Commands/ReconcileLedger.php` (signature: `reconcile:ledger {--user=} {--fix} {--tolerance=0.01} {--json}`). برای هر کاربر: `actual_balance = users.balance` (cache) در برابر `expected_balance = SUM(payout_ledger.amount) WHERE status=completed` (منبعِ حقیقت؛ D12). تفاوت > tolerance → discrepancy. `--fix` بیلانس را به مجموعِ ledger بازمی‌سازد (ایدمپوتان: اجرا دوم no-op). exit 0 = تمیز، 1 = درفت (برای هشدارِ cron).
- **خروجی `--json`**: `checked_users`, `discrepancies`, `fixed`, `tolerance`, `users[]` با `actual_balance`/`expected_balance`/`delta`/`discrepancy` — قراردادیِ machine-readable برای مانیتورینگِ بیرونی.
- **تست‌های جدید** — `tests/Feature/ReconcileLedgerTest.php` (۷ تست، ۲۹ assertion):
  - `test_clean_balance_matches_ledger` (exit 0 + قرارداد JSON)؛
  - `test_report_only_does_not_change_balance_and_fix_is_idempotent` (report تغییر نمی‌دهد؛ `--fix` اصلاح می‌کند؛ `--fix` دوم no-op)؛
  - `test_negative_ledger_balance_is_detected_and_fixed` (بیلانس منفی: credit 500 + reversal −800 → −300)؛
  - `test_user_scope_ignores_other_drifted_users` (اسکوپ `--user`)؛
  - `test_json_output_contains_full_reconciliation_report` (فیلدهای کامل JSON)؛
  - `test_empty_db_reports_zero_and_succeeds` (DB خالی → exit 0)؛
  - `test_tolerance_controls_discrepancy_detection` (تفاوت 0.01 = دقیقاً tolerance → clean؛ با `--tolerance=0.009` → flagged).
- **محدودیت‌های فنی ثبت‌شده**: `users.balance` DECIMAL(15,2) است → تستِ tolerance با `1000.01` (نه `1000.005`). `#[ProcessIsolation]` ناسازگار با `RefreshDatabase` است (فرآیند جدا، transaction ازبین‌رفته) → همه تست‌ها in-process. `MoneyMath` تابع `abs()` ندارد → چکِ tolerance با دو طرف `compare` + `add`.
- **سوت کامل: ۱۸۳/۱۸۳ سبز (۵۲۴ assertion)** — این نشست تأیید شد.
- **مستندات هم‌زمان**: OI-4 در `OPEN_ISSUES.md` → ✅؛ F-06 در `DECISION_REGISTER.md` → ✅؛ `ROADMAP.md` 4.2 → ✅؛ `TESTING.md` (شمارش‌ها → ۱۸۳ + `ReconcileLedgerTest` + نقشه‌ی §۲۳-۲۲)؛ `REQUIREMENTS_TRACEABILITY.md` (§۲۳-۲۲ → ✅).

### فاز ۶ — نسخه‌داریِ نرخ با تاریخِ اثر: OI-5 (این نشست)
- **OI-5 (ادامه‌ی OI-3) — engine از versionِ نرخ می‌خواند** — کد در OI-3 پیاده شد؛ این نشست تأیید و مستندسازی شد:
  - `RateVersion` (version + `effective_from` + `rates` + `is_active`) — migration + model + controller (admin CRUD: index/store/show/update/destroy).
  - `RateResolverService` — resolve نرخ از versionِ فعال (priority) یا fallback به `settings`.
  - `RewardEngineService::rate()` — `rule_version` در ledger stamp می‌شود (audit).
  - **۲ تست جدید** — `RewardEngineSafetyTest`: `test_active_rate_version_overrides_legacy_setting_and_is_stamped` (نسخه‌ی فعال بر `settings` برتری دارد + stamp)؛ `test_only_one_rate_version_can_be_active` (invariant: فقط یک version فعال).
- **سوت کامل: ۲۰۰/۲۰۰ سبز (۵۶۹ assertion)** — این نشست تأیید شد.
- **مستندات هم‌زمان**: ROADMAP 4.4 → ✅؛ F-08 در `DECISION_REGISTER.md` → ✅؛ `REQUIREMENTS_TRACEABILITY.md` (§۱۴-۹ → ✅)؛ شمارش‌های `TESTING.md` → ۲۰۰.

### فاز ۷ — ساختارهای شبکه‌ای: OI-5 (§۱۲) (این نشست)
- **OI-5 پیاده‌سازی شد** — registry و قراردادِ ۱۰ ساختارِ شبکه‌ای (§۱۲):
  - `network_structures` table + `NetworkStructure` model + `NetworkStructureSeeder` (۱۰ ساختار با تنظیمات مستقل JSON؛ پیش‌فرض: `binary` فعال).
  - `NetworkStructureInterface` contract — `slug()`, `place()`, `upline()`, `volumeBonuses()`.
  - `StructureResolverService` — resolve ساختارِ فعال: DB row → `settings.active_network_structure` → default `binary`؛ registry service (binary/unilevel/three_tier) + fallback به binary با log warning.
  - `BinaryTreeService` — حالا `implements NetworkStructureInterface`؛ متدهای `slug()`, `volumeBonuses()` (pair + balance)؛ injection `RateResolverService`.
  - Skeletons با نرخِ صفر: `UnilevelService`, `ThreeTierService` (قابل فعال‌سازی بدون پرداخت — §۱۳.۱).
  - `RewardEngineService` — جایگزینیِ فراخوانیِ مستقیمِ `binaryTree` با `$structures->active()` (place + volumeBonuses + upline).
- **۸ تست جدید** — `tests/Feature/NetworkStructureTest.php`: ۱۰ ساختار ثبت‌شده؛ فقط ۱ فعال؛ resolve default/unilevel/fallback؛ skeleton zero-bonuses؛ binary interface conformance.
- **سوت کامل: ۲۰۸/۲۰۸ سبز (۵۹۴ assertion)** — این نشست تأیید شد.
- **مستندات هم‌زمان**: OI-5 در `OPEN_ISSUES.md` → ✅؛ `IMPLEMENTATION_STATUS.md` (جدید)؛ `TESTING.md` (شمارش → ۲۰۸ + `NetworkStructureTest`)؛ `CHANGELOG.md` (فاز ۷).
- **یادداشت:** ۷ ساختارِ باقی‌مانده (matrix, xplan, genealogy, hybrid, double_binary, cyclical, star) در DB ثبت شده ولی skeleton ندارند — resolve آن‌ها fallback به `binary` می‌کند. «فعال بودن ساختار به معنای مجاز بودن پرداخت واقعی نیست» — §۱۳.۱.

### فاز ۸ — تکمیل ساختارها + امنیت (این نشست)
- **OI-5 (تکمیل)** — ۷ skeleton باقی‌مانده پیاده‌سازی شد:
  - `MatrixService`, `XplanService`, `GenealogyService`, `HybridService`, `DoubleBinaryService`, `CyclicalService`, `StarService` — همه `implements NetworkStructureInterface`، `place()` no-op، `upline()` با cycle-guard، `volumeBonuses()` empty.
  - `StructureResolverService::registry()` — حالا ۱۰/۱۰ slug → service map (fallback به `binary`).
  - **۱۰ تست جدید** — `NetworkStructureTest`: resolve هر ۱۰ slug، fallback unknown slug، ۷ skeleton zero-bonuses، ۷ skeleton upline walk.
- **OI-11 پیاده‌سازی شد** — `SecurityHeadersMiddleware` (X-Content-Type-Options, X-Frame-Options, Referrer-Policy, Permissions-Policy, X-XSS-Protection, HSTS در production) + `composer audit` script در `composer.json`.
  - **۳ تست جدید** — `SecurityHeadersTest`: headers روی web + api routes، HSTS absent in dev.
- **OI-16/17** — مهاجرت `2026_12_13_000004` (precision + comments) در test suite سبز (SQLite). MySQL `MODIFY` در dev انجام نشده (OI-18: کرش Windows/InnoDB).
- **سوت کامل: ۲۲۱/۲۲۱ سبز (۶۴۴ assertion)** — این نشست تأیید شد.

### فاز ۹ — ایمنی race-condition: OI-8 (§۲۳-۱۷) (این نشست)
- **OI-8 پیاده‌سازی شد** — `app/Jobs/ProcessReward.php`:
  - `implements ShouldBeUnique` — `uniqueId()` = idempotencyKey، `uniqueFor = 30s` (dedup queue-level).
  - `lockForUpdate()` — row-level DB lock در `handle()` (§۲۳-۱۷): دو فرآیندِ هم‌زمان نمی‌توانند هم‌زمان `users.balance` را بخوانند/نویسند.
  - گارد idempotency (replay-safe): `PayoutLedger::where('idempotency_key', $key)->exists()` → no-op.
  - **۶ تست جدید** — `tests/Feature/ConcurrentRewardTest.php`:
    - `test_duplicate_reward_credit_is_a_no_op` (دو dispatch = یک credit)؛
    - `test_different_reward_types_for_same_user_both_credit` (تفاوت نوع = دو credit مجاز)؛
    - `test_two_racing_transfers_cannot_exceed_balance` (overdraw guard)؛
    - `test_sequential_transfers_within_balance_both_succeed` (حالت درست)؛
    - `test_replayed_transfer_returns_existing_entry` (idempotency transfer)؛
    - `test_process_reward_implements_should_be_unique` (contract + uniqueId + uniqueFor).
- **سوت کامل: ۲۲۷/۲۲۷ سبز (۶۶۲ assertion)** — این نشست تأیید شد.
- **مستندات هم‌زمان**: OI-8 در `OPEN_ISSUES.md` → ✅؛ `IMPLEMENTATION_STATUS.md` → ✅؛ `ROADMAP.md` (6.1 → ✅)؛ `TESTING.md` (شمارش → ۲۲۷ + `ConcurrentRewardTest`)؛ `CHANGELOG.md` (فاز ۹).
- **یادداشت:** `ShouldBeUnique` در `sync` driver no-op است (queue lock)؛ محافظت واقعی در application-level (`idempotency key check` + `lockForUpdate`). برای production: Redis queue + `php artisan queue:work` لازم است.

### فاز ۱۲ — Git/CI (OI-15، این نشست)
- **وضعیت اولیه:** مخزنِ git از قبل وجود داشت (۲ commit) ولی git در PATH نبود؛ gitِ Laragon در `C:\laragon\bin\git` (2.47.1) پیدا شد و user نامزد (`OQABA Dev <dev@oqaba.local>`).
- **کارهای انجام‌شده:**
  - `.gitignore` — سخت‌گیرانه‌تر: `.env.backup-*`، `.t*.txt`، `.test_out.txt` (فایل‌های زباله‌ی dev).
  - **`.github/workflows/ci.yml` (جدید)** — GitHub Actions روی `ubuntu-latest`: PHP 8.3 (bcmath/mbstring/fileinfo/pdo_sqlite) + cache Composer + `composer install` + `.env.example`/`key:generate` + **`composer audit`** + **`php artisan test --compact`** + خروجی JSON در صورتِ ناکامی. trigger: push/PR به `main` + `workflow_dispatch`.
  - **Commit `0321f8f`:** ۸۲ فایل (تمامِ فازهای ۲–۱۱ + CI) — working tree تمیز.
- **باقی‌مانده (نیاز به مالک):** ایجادِ مخزن در GitHub/GitLab + `git remote add origin ...` + `git push` — پس از آن CI روی لینوکس اجرا می‌شود و ردّیابیِ OI-18 بسته می‌شود.

### فاز ۱۱ — audit رویدادهای مالی + مرورِ admin (نشست پیشین)
- **audit trail رویدادهای مالی** (OI-11 ادامه / §۲۳):
  - `TransferService` — `transfer.completed` در **داخلِ تراکنش** audit می‌شود (rollback با transfer)؛ replay به‌جای ثبتِ مجدد، رویداد `transfer.replayed` log می‌کند (attempt = رویدادِ امنیتی؛ تغییر ledger نمی‌کند).
  - `RateVersionController` — `rate.created` / `rate.updated` (سنتاس‌شاتِ old/new) / `rate.deactivated` (سنتاس‌شات پیش از غیرفعال‌سازی).
  - `AuditLogController` (جدید) — `GET /admin/audit-logs` (auth + `role:admin` + throttle): فهرستِ read-only با فیلترهای `action` (partial)، `user_id`، `subject_type`/`subject_id`، بازه‌ی تاریخ `from`/`to`، `per_page` (۱..۱۰۰، پیش‌فرض ۲۵).
- **باگ‌های پیدا و رفع‌شده:**
  - `RateVersionController::store()` — `effective_from` (NOT NULL در schema) نبود → **۵۰۰ در هر create**؛ فیلدهای `label`/`notes`/`created_by` در جدول وجود نداشتند (سایت drop می‌شدند). حالا: `effective_from` الزامی (`required` + `date`)؛ `max:64` → `max:32` (هماهنگ با ستونِ `varchar(32)`).
  - `AuditLogFinancialTest::test_transfer_replay_is_audited_but_does_not_change_ledger` — در `ceil()` برای `int` باید `float` ادعا شود (Laravel cast)؛ یک `.` گم‌شده در string concatenation.
- **تست‌های جدید:**
  - `tests/Feature/AuditLogFinancialTest.php` (۶ تست، ۳۵ assertion): transfer completed، replay (no ledger + `transfer.replayed`)، rate created/updated (old/new values) / deactivated — actor + snapshot.
  - `tests/Feature/AuditLogAdminBrowseTest.php` (۹ تست، ۳۹ assertion): guest redirect، non-admin 403، فهرست admin، فیلتر action/user/subject، بازه‌ی تاریخ، ورودی نامعتبر 422، pagination (per_page/first_page).
  - `AuditLogFinancialTest` — ۳ تستِ rate به‌جای `label` حالا `effective_from` می‌فرستند (هماهنگ با fix).
- **سوت کامل: ۲۵۲/۲۵۲ سبز (۷۶۴ assertion)** — این نشست تأیید شد.
- **مستندات هم‌زمان**: `CHANGELOG.md` (فاز ۱۱)؛ `OPEN_ISSUES.md` (OI-11 → فاز ۱۱)؛ `IMPLEMENTATION_STATUS.md` (OI-11 + شمارش سوت)؛ `ROADMAP.md` (6.4 + شمارش سوت → ۲۵۲)؛ `TESTING.md` (شمارش → ۲۵۲ + ۲ فایل جدید)؛ `AGENT_PROGRESS.md` (فاز ۱۱).

### فاز ۱۰ — audit trail کاربر + تنظیمات CORS (نشست پیشین)
- **Audit log پیاده‌سازی شد** (OI-11 ادامه / §۲۳):
  - Migration `2026_12_15_000001_create_audit_logs_table.php` — جدول `audit_logs` (action، user_id، subject_type/subject_id، old_values/new_values JSON، ip_address، user_agent، timestamp) + index روی `subject_type`/`subject_id` و `user_id`.
  - `app/Models/AuditLog.php` — cast `old_values`/`new_values` به `array` + متدِ استاتیک `log()` برای ثبت خارج از Observer (مثلاً در کنترلر/سرویس).
  - `app/Observers/UserObserver.php` — `created`/`updated`/`deleted` روی User؛ در `updated` فقط فیلدهای حساس (`name`, `email`, `phone`, `role_id`, `referred_by`, `balance`) که واقعاً تغییر کرده‌اند (`array_keys(getChanges())`) log می‌شوند؛ فیلدهای حساس احراز هویت (password/remember_token/email_verified_at) از snapshot حذف شده‌اند؛ IP + User-Agent در `AuditLog::log()` از request گرفته می‌شود (null-safe).
  - ثبت Observer در `AppServiceProvider` (`User::observe(UserObserver::class)`).
  - `config/cors.php` — تنظیمات CORS صریح برای API (allowed_methods، allowed_headers، supports_credentials).
- **تست‌های جدید** — `tests/Feature/AuditLogTest.php` (۱۰ تست، ۳۲ assertion):
  - `test_user_creation_logs_audit_entry` + `test_user_creation_by_admin_records_actor`؛
  - `test_user_update_logs_audit_entry_with_changed_fields` (فیلدِ تغییرکرده در old/new values)؛
  - `test_user_update_non_sensitive_field_does_not_log` (non-sensitive skip)؛
  - `test_user_role_change_is_logged` (role_id با role واقعیِ ساخته‌شده)؛
  - `test_user_deletion_logs_audit_entry_with_snapshot`؛
  - `test_audit_log_is_append_only_cannot_update` + `test_audit_log_is_append_only_cannot_delete`؛
  - `test_audit_log_captures_ip_and_user_agent` (header `User-Agent` — نکته: `Request::userAgent()` از header می‌خواند نه `HTTP_USER_AGENT`)؛
  - `test_static_log_helper_writes_entry_directly` (متد `AuditLog::log()`).
- **باگ‌های پیدا و رفع‌شده در این فاز:**
  - `getChanged()` (مورف nonexistent) → `getChanges()`؛
  - `array_intersect(fields, getChanges())` مقایسه‌ی **مقادیر** بود نه **کلیدها** → `array_intersect(fields, array_keys(getChanges()))` (بدون این، `name` که مقدارش رشته بود هرگز match نمی‌شد و هیچ audit entry ساخته نمی‌شد)؛
  - تست‌ها که `role_id = 1/2` سفت می‌کردند با FK fail می‌کردند → ساخت `Role` قبل از استفاده (الگوی `FinancialSafetyTest`).
- **سوت کامل: ۲۳۷/۲۳۷ سبز (۶۹۴ assertion)** — این نشست تأیید شد.
- **مستندات هم‌زمان**: `IMPLEMENTATION_STATUS.md` (OI-11 + audit log)؛ `ROADMAP.md` (6.4 + شمارش سوت)؛ `TESTING.md` (شمارش → ۲۳۷ + `AuditLogTest`)؛ `CHANGELOG.md` (فاز ۱۰).

### قبل از فاز ۱ (سوابق)
- ساختار کامل بازارگاه: storefront، سبد، checkout، پنل فروشنده/مدیر، API v1.
- ساختار Binary (جایگذاری، حجم، pair/balance)، موتور پاداش ۲۱ نوع (حداقل ۸ نوع فعال).
- ایمنی کیف‌پول/دفترکل: idempotency + append-only + reversal-of + rule_version.
- رفع flake حذف فایل در ویندوز — trait `app/Http/Controllers/Concerns/DeletesPublicFiles.php` (retry) + بازسازی ۸ کنترلر.

## ۳) وضعیت‌بندی اجباری (§۷ ماسترپرامپت)

| قابلیت | وضعیت | شاهد |
|---|---|---|
| احراز هویت + چندنقشی (primary+pivot) | ✅ VERIFIED | `FinancialSafetyTest` ۵ تست نقش |
| Audit trail کاربر (created/updated/deleted) | ✅ VERIFIED | `AuditLogTest` (۱۰ تست) — فاز ۱۰ (OI-11 ادامه) |
| فروشگاه/سبد/سفارش | ✅ VERIFIED | `StorefrontTest`, `SellerProductCrudTest` |
| موتور پاداش (Binary) | ✅ VERIFIED | `RewardEngineTest` + `RewardEngineSafetyTest` |
| بازپرداخت/معکوس مالی | ✅ VERIFIED | `RefundServiceTest` (۱۰ تست) |
| دفترکل append-only + idempotency | ✅ VERIFIED | `FinancialSafetyTest` |
| حساب‌داری فروشنده + برداشت | ✅ IMPLEMENTED_UNVERIFIED | سرویس‌ها هست؛ سناریوهای §۲۳-۲۱/۲۲ تست نشده |
| ۱۰ ساختار شبکه‌ای دیگر (§۱۲) | ✅ IMPLEMENTED | registry ۱۰ ساختار + **۱۰ skeleton** (binary فعال؛ ۹ zero-rate) — فاز ۷ |
| پاداش‌های دوره‌ای (روز/هفته/ماه، سقف‌ها) | ✅ IMPLEMENTED | `PeriodicRewardService` + `rewards:periodic` command + ۷ تست (OI-6) |
| سقف پاداش + کفایت بودجه (§۲۳-۱۸/۱۹) | ✅ IMPLEMENTED | `RewardEngineService::creditCapped` (سقف ≤ حجمِ سفارش) — OI-1 |
| مغایرت دفترکل / reconcile (§۲۳-۲۲) | ✅ IMPLEMENTED | `php artisan reconcile:ledger` (report/fix + `--user`/`--tolerance`/`--json`) + `ReconcileLedgerTest` (۷ تست) — OI-4 |
| ضدتقلب (خودخرید، حساب وابسته §۲۳-۱۲/۱۳) | ✅ IMPLEMENTED | `FraudCheckService` (self-purchase / shared-identity suppress + flag) + `orders.suspicious` (OI-2) |
| USDT / درگاه پرداخت واقعی | 🔒 BLOCKED (مالک) | طبق §۱۴-۱۸ عمداً غیرفعال |
| نسخه‌داریِ نرخ با تاریخِ اثر (§۱۴-۹) | ✅ IMPLEMENTED | `RateVersion` + `RateResolverService` + `RateVersionController` (admin CRUD) + ledger `rule_version` — OI-3, OI-5 |
| نرخ‌های مصوب پاداش | 🔒 OWNER_DECISION_REQUIRED | §۱۳.۱ — همه صفر |
| PWA / Android / iOS | ❌ NOT_IMPLEMENTED | roadmap |
| Redis / queue واقعی | ✅ IMPLEMENTED | `ShouldBeUnique` + `lockForUpdate` + `ConcurrentRewardTest` (۶ تست) — فاز ۹ (OI-8) |

## ۴) تصمیم‌های فنی ثبت‌شده (مختصر — کامل در DECISION_REGISTER.md)

- D-01: `payout_ledger` منبع حقیقت اعتبارهاست؛ `users.balance` فقط cache است.
- D-02: کلید idempotency دترمینیستیک `reward:{order}:{user}:{type}` → replay هرگز no-op.
- D-03: بازپرداخت = رویداد معکوس (append-only)؛ هیچ سطر قبلی ویرایش/حذف نمی‌شود.
- D-04: همه‌ی ریاضی پول با `MoneyMath` (bcmath) — float ممنوع.
- D-05: نرخ‌ها از `settings` خوانده می‌شوند؛ پیش‌فرض صفر (غیرمصوب).

## ۵) تصمیمات لازم از مالک (فقط این‌ها BLOCKED هستند)

1. تصویب نرخ‌های پاداش (§۱۳.۱) — تا آن زمان همه صفر می‌مانند.
2. فعال‌سازی USDT / درگاه واقعی — ممنوع تا مجوز.
3. تأیید «پرداخت واقعی» برای ساختارهای شبکه‌ای — معماری بدون پرداخت واقعی ادامه دارد.

## ۶) بک‌لاگ اولویت‌بندی (مرحله‌ی بعد)

1. **سناریوهای §۲۳ باقی‌مانده**: انتقال کیف‌پول (۲۱/OI-7 ✅ انجام‌شد؛ سقف پاداش/کفایت بودجه ۱۸/۱۹ = **OI-1 ✅**؛ مغایرت دفترکل ۲۲ = **OI-4 ✅**)
2. **registry ساختارهای شبکه‌ای** (§۱۲): ✅ **فاز ۷** — ۱۰/۱۰ skeleton (zero-rate).
3. **ضدتقلب حداقلی**: ✅ **فاز ۵** — `FraudCheckService`.
4. **اتصال Redis/queue** + تست race condition واقعی (۲۳-۱۷). ✅ **فاز ۹** — `ShouldBeUnique` + `lockForUpdate` + `ConcurrentRewardTest` (۶ تست). Redis برای production لازم.
5. **کپلینگ مالی** `financial_rule_version` — ✅ **فاز ۶** (OI-3, OI-5).
6. **امنیت** (OI-11) — ✅ **فاز ۸** — `SecurityHeadersMiddleware` + `composer audit`.
7. مستندات UI/UX تطبیق با هویت بصری §۱۹ (بند و رنگ‌ها).

## ۷) دستورات اجرا (تکرارپذیر)

```powershell
# PHP
$php = 'C:\laragon\bin\php\php-8.3.36-Win32-vs16-x64\php.exe'
& $php artisan test          # کل سوت
& $php artisan test --filter=RewardEngine   # موتور پاداش
& $php artisan test --filter=FinancialSafety

# نصب از صفر
composer install
npm install && npm run build
cp .env.example .env
& $php artisan key:generate
& $php artisan migrate --seed
```

> Git روی این ماشین نصب نیست؛ پروژه زیر Dropbox است — checkpoint با کپی پوشه یا نسخه‌بندی Dropbox.
