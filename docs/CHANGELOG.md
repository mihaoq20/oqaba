# CHANGELOG (OQABA)

## 1405/09/23 — 2026-12-15

### فاز ۱۲ — Git/CI (OI-15 — بخشِ محلّی)
- **Git/CI:** `.gitignore` سخت‌گیرانه‌تر (`.env.backup-*`، `.t*.txt`، `.test_out.txt`) + **`.github/workflows/ci.yml` (جدید)** — GitHub Actions روی `ubuntu-latest`: PHP 8.3 (`bcmath`/`mbstring`/`fileinfo`/`pdo_sqlite`) + cache Composer + `composer install` + `.env.example`/`key:generate` + **`composer audit`** + **`php artisan test --compact`** + خروجی JSON در ناکامی. Trigger: push/PR به `main` + `workflow_dispatch`.
- **Commit `0321f8f`:** ۸۲ فایل (فازهای ۲–۱۱ + CI) — working tree تمیز.
- **باقی‌مانده (تصمیمِ مالک):** remote GitHub/GitLab + `git push` → اجرای CI روی لینوکس = بسته‌شدن ردّیابیِ **OI-18**.

### فاز ۱۱ — audit trail رویدادهای مالی + مرور admin: OI-11 ادامه (§۲۳)
- **Feature (امنیت — OI-11 ادامه):**
  - `TransferService` — `transfer.completed` در **داخلِ تراکنش** audit می‌شود (rollback با transfer)؛ replay به‌جای ثبتِ مجدد، رویداد `transfer.replayed` log می‌کند (attempt = رویداد امنیتی).
  - `RateVersionController` — تغییر نرخ = رویداد مالیِ بالا-اولویت: `rate.created` (نسخه، `effective_from`، rates)، `rate.updated` (سنتاس‌شاتِ قبل/بعد از تغییر)، `rate.deactivated` (سنتاس‌شات پیش از غیرفعال‌سازی).
  - `AuditLogController` (جدید) — فهرستِ **read-only** audit log برای admin با فیلترهای `action` (partial)، `user_id`، `subject_type`/`subject_id`، بازه‌ی تاریخ `from`/`to` و صفحه‌بندی `per_page` (۱..۱۰۰) — `GET /admin/audit-logs` (auth + `role:admin` + throttle).
- **Fix (endpoint نرخ — باگ پیدا و رفع‌شده):** `store()` بدون `effective_from` (NOT NULL در schema) → **۵۰۰ در هر create**؛ فیلدهای `label/notes/created_by` در جدول وجود نداشتند و ساکت drop می‌شدند. حالا: `effective_from` الزامی (`required` + `date`)، `max:64` → `max:32` (هماهنگ با ستون)، و `update()`/`destroy()` هم روی ستون‌های واقعی کار می‌کنند.
- **Test:** `tests/Feature/AuditLogFinancialTest.php` (۶ تست — transfer completed/replayed + rate created/updated/deactivated با actor و old/new values) + `tests/Feature/AuditLogAdminBrowseTest.php` (۹ تست — guest redirect، non-admin 403، فهرست admin، فیلتر action/user/subject/date-range، ردّ ورودی نامعتبر 422، pagination). **سوت کامل: ۲۵۲/۲۵۲ سبز (۷۶۴ assertion).**
- **مستندات:** `OPEN_ISSUES.md` (OI-11 → فاز ۱۱)، `IMPLEMENTATION_STATUS.md` → ✅، `ROADMAP.md` (6.4 + شمارش سوت → ۲۵۲)، `TESTING.md` (شمارش → ۲۵۲ + ۲ فایل جدید)، `AGENT_PROGRESS.md` (فاز ۱۱).

### فاز ۱۰ — audit trail کاربر + CORS: OI-11 ادامه (§۲۳)
- **Feature (امنیت — OI-11 ادامه):** audit trail برای رویدادهای حساس کاربر:
  - Migration `2026_12_15_000001_create_audit_logs_table.php` — جدول `audit_logs`: `action`, `user_id` (actor), `subject_type`/`subject_id` (polymorphic), `old_values`/`new_values` (JSON), `ip_address`, `user_agent`, timestamps + index روی actor/subject.
  - `app/Models/AuditLog.php` — cast JSON به `array` + متد استاتیک `AuditLog::log()` برای ثبت خارج از Observer.
  - `app/Observers/UserObserver.php` — `created`/`updated`/`deleted`؛ در `updated` فقط فیلدهای حساس (`name`, `email`, `phone`, `role_id`, `referred_by`, `balance`) که واقعاً تغییر کرده‌اند (`array_keys($user->getChanges())`) log می‌شوند؛ فیلدهای احراز هویت (password/remember_token/email_verified_at) از snapshot حذف شده‌اند؛ IP + User-Agent در `AuditLog::log()` null-safe.
  - Observer در `AppServiceProvider` ثبت شد (`User::observe(UserObserver::class)`).
  - `config/cors.php` — تنظیمات CORS صریح (allowed_methods/headers + `supports_credentials`).
- **Fix ( Observer — باگ‌های پیدا و رفع‌شده):** `getChanged()` (متد موجود نیست) → `getChanges()`؛ `array_intersect(fields, getChanges())` مقایسه‌ی **مقادیر** بود نه **کلیدها** → `array_intersect(fields, array_keys(getChanges()))`.
- **Test:** `tests/Feature/AuditLogTest.php` — ۱۰ تست (۳۲ assertion): creation (+ actor admin)، update با changed fields، non-sensitive skip، role change (با role واقعی)، deletion snapshot، append-only (no update/delete)، IP + User-Agent (header `User-Agent` — `Request::userAgent()` از header می‌خواند)، static log helper. **سوت کامل: ۲۳۷/۲۳۷ سبز (۶۹۴ assertion).**
- **مستندات:** `OPEN_ISSUES.md` (OI-11 → audit log)، `IMPLEMENTATION_STATUS.md` → ✅، `ROADMAP.md` (6.4 → ✅ + شمارش سوت → ۲۳۷)، `TESTING.md` (شمارش → ۲۳۷ + `AuditLogTest`)، `AGENT_PROGRESS.md` (فاز ۱۰).

### فاز ۹ — ایمنی race-condition: OI-8 (§۲۳-۱۷)
- **Feature (ایمنی — OI-8 / §۲۳-۱۷):** `app/Jobs/ProcessReward.php` — ایمنیِ فرآیندِ هم‌زمان:
  - `implements ShouldBeUnique` — `uniqueId()` = idempotencyKey (dedup در queue-worker)؛ `uniqueFor = 30s` (lock نوری).
  - `lockForUpdate()` — row-level DB lock: دو فرآیندِ هم‌زمان نمی‌توانند هم‌زمان `users.balance` را بخوانند/نویسند.
  - گارد idempotency: `PayoutLedger::where('idempotency_key', $key)->exists()` → no-op (replay-safe).
  - **یادداشت:** `ShouldBeUnique` در `sync` driver no-op است (queue lock)؛ محافظت واقعی در application-level. برای production: Redis queue لازم.
- **Test:** `tests/Feature/ConcurrentRewardTest.php` — ۶ تست (۱۸ assertion):
  - `test_duplicate_reward_credit_is_a_no_op` (دو dispatch = یک credit)؛
  - `test_different_reward_types_for_same_user_both_credit` (تفاوت نوع = دو credit)؛
  - `test_two_racing_transfers_cannot_exceed_balance` (overdraw guard)؛
  - `test_sequential_transfers_within_balance_both_succeed` (حالت درست)؛
  - `test_replayed_transfer_returns_existing_entry` (idempotency transfer)؛
  - `test_process_reward_implements_should_be_unique` (contract + uniqueId + uniqueFor).
  - **سوت کامل: ۲۲۷/۲۲۷ سبز (۶۶۲ assertion).**
- **مستندات:** `OPEN_ISSUES.md` (OI-8 → ✅)، `IMPLEMENTATION_STATUS.md` → ✅، `ROADMAP.md` (6.1 → ✅)، `TESTING.md` (شمارش → ۲۲۷ + `ConcurrentRewardTest`)، `AGENT_PROGRESS.md` (فاز ۹)، `CHANGELOG.md`.

## 1405/09/22 — 2026-12-14

### فاز ۷ — ساختارهای شبکه‌ای: OI-5 (§۱۲)
- **Feature (معماری — OI-5 / §۱۲):** registry و قراردادِ ۱۰ ساختارِ شبکه‌ای:
  - `network_structures` table + `NetworkStructure` model + `NetworkStructureSeeder` (۱۰ ساختار با تنظیمات مستقل JSON).
  - `NetworkStructureInterface` contract (`slug`, `place`, `upline`, `volumeBonuses`).
  - `StructureResolverService` — resolve ساختارِ فعال (DB → setting → default `binary`).
  - `BinaryTreeService` implements interface + `volumeBonuses()` (pair/balance) + injection `RateResolverService`.
  - Skeletons با نرخِ صفر: `UnilevelService`, `ThreeTierService` (قابل فعال‌سازی بدون پرداخت).
  - `RewardEngineService` — جایگزینیِ فراخوانیِ مستقیمِ `binaryTree` با `$structures->active()` (place + volumeBonuses + upline).
- **Test:** `tests/Feature/NetworkStructureTest.php` — ۸ تست (۱۰ ساختار ثبت‌شده، فقط ۱ فعال، resolve default/unilevel/fallback، skeleton zero-bonuses، binary interface). **سوت کامل: ۲۰۸/۲۰۸ سبز (۵۹۴ assertion).**
- **مستندات:** `OPEN_ISSUES.md` (OI-5 → ✅)، `IMPLEMENTATION_STATUS.md` (جدید)، `TESTING.md` (شمارش → ۲۰۸ + `NetworkStructureTest`)، `AGENT_PROGRESS.md` (فاز ۷)، `CHANGELOG.md`.
- **یادداشت:** ۷ ساختارِ باقی‌مانده (matrix, xplan, genealogy, hybrid, double_binary, cyclical, star) در DB ثبت شده ولی skeleton ندارند — resolve آن‌ها fallback به `binary` می‌کند (log warning). «فعال بودن ساختار به معنای مجاز بودن پرداخت واقعی نیست» — §۱۳.۱.

### فاز ۶ — نسخه‌داریِ نرخ با تاریخِ اثر: OI-5 (ادامه‌ی OI-3)
- **Feature (مالی — OI-5 / §۱۴-۹):** engine از versionِ فعالِ نرخ می‌خواند (نه فقط `settings` سطحی):
  - `RateVersion` model (version, `effective_from`, `rates`, `is_active`) + migration `2026_12_13_000001` — invariant: فقط یک version فعال.
  - `RateResolverService` — resolve نرخ از active version (priority) → fallback به `settings`.
  - `RewardEngineService::rate()` — `rule_version` stamp در `payout_ledger` (audit).
  - `RateVersionController` — admin CRUD (index/store/show/update/destroy) با `throttle:10,1` + `RoleMiddleware('admin')`.
  - Routes: `GET/POST /admin/rates`, `GET/PATCH/DELETE /admin/rates/{version}`.
- **Test:** `tests/Feature/RewardEngineSafetyTest.php` — ۲ تست جدید:
  - `test_active_rate_version_overrides_legacy_setting_and_is_stamped` (نسخه‌ی فعال 10% بر settings 5% برتری دارد؛ ledger `rule_version` = `2.0.0`)
  - `test_only_one_rate_version_can_be_active` (activate نسخه‌ی جدید → نسخه‌ی قبلی غیرفعال می‌شود؛ فقط 1 فعال)
  - **سوت کامل: ۲۰۰/۲۰۰ سبز (۵۶۹ assertion).**
- **مستندات:** `ROADMAP.md` (4.4 → ✅)، `DECISION_REGISTER.md` (F-08 → ✅)، `REQUIREMENTS_TRACEABILITY.md` (§۱۴-۹ → ✅)، `TESTING.md` (شمارش‌ها → ۲۰۰ + نقشه‌ی §۱۴-۹)، `AGENT_PROGRESS.md` (فاز ۶).
- **یادداشت:** نرخ‌های مصوب همچنان صفر (§۱۳.۱) — نسخه‌داریِ ساختاری آماده است؛ فعال‌سازی با `RateVersionController` توسط admin.

## 1405/09/21 — 2026-12-12

### فاز ۵ — ایمنی مالی: OI-4 مغایرت دفترکل (reconcile ledger ↔ balance)
- **Feature (مالی — OI-4):** `app/Console/Commands/ReconcileLedger.php` — `php artisan reconcile:ledger {--user=} {--fix} {--tolerance=0.01} {--json}`. برای هر کاربر، `users.balance` (cache) با مجموعِ `payout_ledger.amount` (منبعِ حقیقت؛ D12) مقایسه می‌شود؛ تفاوت > tolerance = درفت. `--fix` بیلانس را از ledger بازمی‌سازد (ایدمپوتان). خروجی `--json` با `checked_users/discrepancies/fixed/tolerance/users[]` (actual/expected/delta/discrepancy). exit 0 = تمیز، 1 = درفت (برای cron/هشدار).
- **Ops (سکول):** `routes/console.php` — `reconcile:ledger` به‌صورت **report-only** (بدون `--fix`) روزانه ساعت ۰۳:۰۰ سکول می‌شود تا درفتِ بیلانس را با exit code 0/1 هشدار دهد. `--fix` عمداً سکول **نمی‌شود** (بازمسازیِ بیلانس عملیاتیِ آگاهانه و تأییدشده است)؛ `withoutOverlapping` هم حذف شد چون report-only نیازی به قفل ندارد و به cache/Redis وابسته نمی‌ماند. تأییدِ ثبت: `php artisan schedule:list` → `0 3 * * * php artisan reconcile:ledger` (در این ماشین با `CACHE_STORE=array`؛ چون `.env` روی redis است که اجرا نیست — در `.env.example`/تست cache = database/array است).
- **Test:** `tests/Feature/ReconcileLedgerTest.php` — ۷ تست (۲۹ assertion): clean → exit 0؛ report-only بدون تغییر + `--fix` ایدمپوتان؛ بیلانس منفی (credit 500 + reversal −800 → −300)؛ اسکوپ `--user`؛ قرارداد کامل JSON؛ DB خالی → exit 0؛ tolerance (0.01 clean / 0.009 flagged). **سوت کامل: ۱۸۳/۱۸۳ سبز (۵۲۴ assertion).**
- **مستندات:** `OPEN_ISSUES.md` (OI-4 → ✅)، `DECISION_REGISTER.md` (F-06 → ✅)، `ROADMAP.md` (4.2 → ✅)، `TESTING.md` (شمارش‌ها → ۱۸۳ + نقشه‌ی §۲۳-۲۲)، `REQUIREMENTS_TRACEABILITY.md` (§۲۳-۲۲ → ✅)، `AGENT_PROGRESS.md` (فاز ۵).
- **یادداشت‌های فنی:** `users.balance` DECIMAL(15,2) (مقدارِ sub-cent مثل 1000.005 ذخیره نمی‌شود — تستِ tolerance با 1000.01). `#[ProcessIsolation]` ناسازگار با `RefreshDatabase` (transaction در فرآیندِ جدا ازبین می‌رود) → همه تست‌ها in-process. `bootstrap/app.php` auto-discovery را غیرفعال نمی‌کند → ثبتِ دستیِ command لازم نیست.

### فاز ۴ — ایمنی مالی: OI-1 سقف پاداش + کفایت بودجه
- **Fix (مالی — OI-1):** `app/Services/RewardEngineService.php` — `creditCapped()` + `perOrderPayoutCap()`: سقفِ پرداختِ هر سفارش ≤ `final_amount` (پیش‌فرض ۱۰۰٪، قابل‌تغییر با `max_reward_percent_of_order`). پرداخت به حجمِ سفارش (بودجه‌ی incoming volume) clamp می‌شود — invariant ضدهرمی (پرداخت ≤ حجم). ۷ نقطه‌ی اعتبارسنجی (pair/balance/sponsor/depth/first/repeat/referral) از cap رد می‌شوند و بودجه‌ی باقی‌مانده بین انواع پاداش تقسیم می‌شود.
- **Test:** `tests/Feature/RewardEngineSafetyTest.php` — `test_per_order_payout_cannot_exceed_volume_cap` (۴ assertion). **سوت کامل: ۱۷۶/۱۷۶ سبز (۴۹۵ assertion).**
- **Docs:** `OPEN_ISSUES.md` (OI-1 → ✅)، `DECISION_REGISTER.md` (F-05 → ✅)، `ROADMAP.md` (جدید — ۴.۱ → ✅)، `SECURITY.md` (§۶)، `REQUIREMENTS_TRACEABILITY.md` (§۲۳)، `TESTING.md` (شمارش‌ها → ۱۷۶)، `AGENT_PROGRESS.md` (فاز ۴)، `ARCHITECTURE.md`، `DEPLOYMENT.md`.

### فاز ۲ — ادامه‌ی خودکار
- **Fix (مالی):** `app/Services/RewardEngineService.php` — `rate()` دیگر نرخ را `(int)` نمی‌کند؛ نرخ اعشاری (مثل 3.5) دقیق اعمال می‌شود + گارد `is_numeric` (مقدار نامعتبر → 0). پیش‌از-این باگ یک نرخ 3.5% را به 3% تبدیل و پرداخت را نادرست می‌کرد (§۱۴-۱۴).
- **Test:** `tests/Feature/RewardEngineSafetyTest.php` — ۵ تست جدید:
  - `test_fractional_rate_is_applied_exactly_not_truncated` (رگرسیونی باگ int-cast)
  - `test_replayed_order_does_not_double_credit` (webhook تکراری §۲۳-۱۵)
  - `test_unapproved_rates_credit_nothing` (§۱۳.۱)
  - `test_second_order_uses_repeat_purchase_rate`
  - `test_referral_bonus_credited_to_distinct_referrer` (§۱۶)
- **Docs:** `docs/AGENT_PROGRESS.md`, `docs/OPEN_ISSUES.md`, `docs/CHANGELOG.md`, `docs/PROJECT_MASTER.md`, `docs/ARCHITECTURE.md`, `docs/DATABASE.md`, `docs/TESTING.md`, `docs/SECURITY.md`, `docs/DECISION_REGISTER.md`, `docs/REQUIREMENTS_TRACEABILITY.md`, `docs/DEPLOYMENT.md`
- **Cleanup:** حذف `C:\oqaba-testcopy` (۱۲۷ مگابایت، کپی تکراری — قبل از حذف با SHA-256 هویت‌یابی شد)، حذف `build/` و فایل‌های موقت `*_out.txt`.
- **Fix (سخت‌افزاری):** flake حذف فایل در ویندوز — trait `DeletesPublicFiles` (retry با backoff) + بازسازی ۸ کنترلر + رگرسیون `BinaryTreeServiceTest`.

### فاز ۱ — هسته‌ی ایمنی مالی (جزئیات در `phase1-financial-safety-report.md`)
- **Fix (مالی ×۵):** lost-absorption pro-rata؛ درِ وضعیت `partially_refunded`؛ گارد idempotency با `LIKE`؛ سقف معکوس `add` به‌جای `sub` (باگ over-refund)؛ import `RuntimeException` در `Reward`.
- **Fix:** ستون خیانی `name` در `SettingSeeder` (کرش واقعی `db:seed`).
- **Test:** ۳۸ تست جدید (`MoneyMathTest` ۱۰، `RefundServiceTest` ۱۰، `FinancialSafetyTest` ۱۸).

### ساختار پایه (قبل از فاز ۱)
- بازارگاه چندفروشندگی + سبد/checkout + پنل فروشنده/مدیر + API v1.
- ساختار Binary + موتور پاداش + دفترکل ایمن (idempotency/append-only/reversal).
- احراز هویت چندنقشی (primary + pivot) + `RoleMiddleware`.
