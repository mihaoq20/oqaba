# DECISION REGISTER — عُقابا (OQABA)

نمودارِ تصمیماتِ معماری/فنی + دلیل + وضعیت + جایگزین‌ها.
منبع: `docs/AGENT_PROGRESS.md` (بخش «نمودار تصمیمات» D10–D16) + فایل‌های واقعیِ کد (مستندسازی‌شده در همین جلسه).

> وضعیت: ✅ اجراشده/تأییدشده · 🟨 در حال انجام/مقید · ⬜ باز/نیازمند تصمیم
> برای هر «باز» به `docs/OPEN_ISSUES.md` ارجاع دارد.

## A) تصمیمات پایه (از پروژه‌ی اولیه)

| کد | تصمیم | دلیل | جایگزین ردشده | وضعیت |
|---|---|---|---|---|
| D10 | **پول فقط با `App\Support\MoneyMath` (bcmath/decimal)**؛ ممنوع: `round(,2)`، `float` | دقیق بودن مالی (§۱۴-۱۴) | `float`/`bcadd` خام | ✅ (تست: `MoneyMathTest`) |
| D11 | **Idempotency با کلید یکتا در `payout_ledger.idempotency_key`** | تکرار webhook = no-op (§۱۴-۱۳/§۲۳-۱۵) | retry بدون guard | ✅ (تست: `WalletLedgerTest`, `RewardEngineSafetyTest`) |
| D12 | **`payout_ledger` منبعِ حقیقت (append-only)؛ `users.balance` فقط cache** | حقیقت واحد مالی (§۱۴-۱۵/§۲۰) | مستقیم update balance | ✅ (تست: `RefundServiceTest`) |
| D13 | **نرخ‌ها از مودل `Setting`؛ `rate()` بدون truncation** (نرخ کسری مثل `3.5` مجاز) | جلوگیری از truncate (§۱۴-۱۴) | `(int) config(...)` | ✅ (تست: `test_fractional_rate_is_applied_exactly_not_truncated`) |
| D14 | **پردازش پاداش با Job `ProcessReward` (sync در dev، queued در prod)** | ایزوله‌سازی + قابلیت تکرار | فراخوانی هم‌زمان مستقیم | ✅ |
| D15 | **درخت دودویی با `BinaryTreeService` (place/addVolume/…)** | محاسبه‌ی جفت/تعادل | محاسبه‌ی خطی | ✅ (تست: `BinaryTreeServiceTest`) |
| D16 | **رویداد معکوس بازپرداخت** (ledger entry منفی) به‌جای حذف | event sourcing مالی (§۲۰) | DELETE رکورد | ✅ (تست: `RefundServiceTest`) |

## B) تصمیماتِ ایمنیِ مالی (فاز ۲/۳ — این کار)

| کد | تصمیم | دلیل | جایگزین | وضعیت |
|---|---|---|---|---|
| F-01 | **کسریِ نرخ دقیق، نه truncation** | نرخ‌ها ممکن است کسری باشند | int-cast | ✅ (`D13`) |
| F-02 | **Idempotency تکرارِ order** — یک رکورد per (order,user,type) | امنیت در برابر replay | بدون guard | ✅ (`D11`) |
| F-03 | **نرخِ بدون‌تصویب = پرداختِ صفر** | §۱۳.۱ — فقط نرخ‌های تأییدشده | پیش‌فرضِ غیرصفر | ✅ (تست‌شده) |
| F-04 | **معرف ≠ آپلاین** — referral_bonus فقط به referrer | §۱۶ | اعتبارسنجی مشترک | ✅ (تست‌شده) |
| F-05 | **Budget/cap guard در `RewardEngineService`** — سقفِ پرداختِ هر سفارش ≤ `final_amount` (clamp به بودجه‌ی باقی‌مانده) | §۲۳-18/19 — سقف پاداش + کفایت بودجه؛ پیش‌فرض ۱۰۰٪ حجمِ سفارش، قابل‌تغییر با `max_reward_percent_of_order` | بدون سقف | ✅ (OI-1) — تست: `test_per_order_payout_cannot_exceed_volume_cap` |
| F-06 | **دستور reconcile (ledger ↔ balance)** — `php artisan reconcile:ledger` با `--fix`/`--user`/`--tolerance`/`--json` و exit 0/1 | §۲۳-22 — حقیقت واحد مالی (D12)؛ cache قابل بازسازی از ledger است؛ نظارتِ cron با کدِ خروجی | بدون نظارت | ✅ (OI-4) — تست: `ReconcileLedgerTest` (۷ تست) |
| F-07 | **Anti-fraud (خرید از خود / self-purchase)** | §۲۳-15 | بدون guard | ⬜ باز (OI-2) |
| F-08 | **نسخه‌داریِ نرخ با تاریخِ اثر** — `RateVersion` + `RateResolverService` (priority: version > settings) + `RateVersionController` (admin CRUD) + `rule_version` stamp در ledger | §۱۴-۹ — audit و تغییرِ نرخ از تاریخِ مؤثر؛ engine باید از versionِ فعال بخواند | بدون version (فقط `settings` flat) | ✅ (OI-3, OI-5) — تست: `test_active_rate_version_overrides_legacy_setting_and_is_stamped`, `test_only_one_rate_version_can_be_active` |

## C) تصمیماتِ زیرساخت / Dev (این جلسه)

| کد | تصمیم | دلیل | وضعیت |
|---|---|---|---|
| S-01 | **SQLite + queue `sync` + `database` cache** برای dev/test | بدون وابستگی (Redis)؛ تست‌های sync | ✅ (`.env.example`) |
| S-02 | **`RefreshDatabase`** برای تست‌ها (migrate روی هر تست) | ایزوله‌سازی | ✅ |
| S-03 | **کرشِ native (segfault) تحت بارِ کاملِ سوت = OI-18**، نه «تستِ ناکام» | شواهد: `0xC0000005`/`0xC000000D`، هر دو بیلد 8.3.33/8.3.36، تک‌فایل سبز، `:memory:`+`array`+`sync` (نه I/O فایل) | ✅ ثبت شد |
| S-04 | **CI روی لینوکس** برای ردّیابی/حلِ قطعیِ OI-18 | `--process-isolation` **آزموده شد و حلش نمی‌کند** (۴ کرشِ child-process + ۱۳× کندتر)؛ ویندوز/Laragon root-cause است | ⬜ باز (OI-18) |

## D) سیاست‌های مستندسازی (الزامِ master prompt)

- هر قابلیت/تغییر مهم: **به‌روزرسانی هم‌زمان** `CHANGELOG.md` + `docs/*` + `docs/TESTING.md` + `docs/DECISION_REGISTER.md`.
- **تست‌های سبز قبل از commit** — هرگز «تستِ ناکام» commit نمی‌شود.
- **گزارش‌دهی صادقانه**: اگر تست ناکام/فلکی باشد، **با شواهد** گزارش شود (نه cover-up با تغییر کد).
