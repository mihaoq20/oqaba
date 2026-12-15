# TESTING — عُقابا (OQABA)

نحوه‌ی تست، پوشش‌ها، نقشه‌ی پوشش، و دستور اجرا — **بر اساس فایل‌های واقعیِ موجود در دایرکتوری `tests/`** (شمارش‌ها مستقیم از دیسک گرفته‌شده‌اند).

## 1) چارچوب و راه‌اندازی
- **PHPUnit 12.5.9** + `php artisan test` (پوشش از `vendor/bin/phpunit` هم ممکن است).
- **PHP:** 8.3.36 (ویندوز / Laragon).
- **پایگاه تست:** SQLite در حافظه‌ی/فایل `:memory:`/`file` با `RefreshDatabase` (migrations روی هر تست).
- **بدون نیاز به سرور/Redis** در dev: queue `sync` است؛ بنابراین `ProcessReward` (که `ShouldQueue` است) هم‌زمان اجرا می‌شود و اثرش بلافاصله در `payout_ledger` و `users.balance` قابل ادعاست.

## 2) دستورات اجرا
```bash
# کل سوت (توصیه‌شده برای گزارش)
php artisan test --compact

# فقط Unit
php artisan test --testsuite=Unit

# فقط Feature / یا یک فایل یا یک تست
php artisan test tests/Feature/RewardEngineSafetyTest.php
php artisan test --filter=test_fractional_rate_is_applied_exactly_not_truncated

# خروجی JSON برای CI
php artisan test --compact --json
```

## 3) نقشه‌ی پوشش (فایل ← تعداد تست)
> مجموع: **۲۵۲ تست** (۷۶۴ assertion). درخت واقعی: `tests/Unit`، `tests/Feature`، `tests/Feature/Api`، `tests/Feature/Auth`.

### Unit — `tests/Unit` (۲۳)
| فایل | تست‌ها | هدف |
|---|---|---|
| `Unit/MoneyMathTest.php` | ۱۰ | ریاضی پول (bcmath/decimal: normalize, round, percent, compare, isZero) |
| `Unit/BinaryTreeServiceTest.php` | ۱۲ | درخت دودویی: `place`, `addVolume`, `pairBonusDelta`, `balanceBonusDelta`, `upline` |
| `Unit/ExampleTest.php` | ۱ | health |

### Feature — هسته‌ی مالی و ایمنی — `tests/Feature` (۱۳۷)
| فایل | تست‌ها | هدف |
|---|---|---|
| `WalletLedgerTest.php` | ۲۲ | `payout_ledger` append-only + `users.balance` cache + idempotency |
| `FinancialSafetyTest.php` | ۱۸ | سناریوهای ایمنی مالی (§۱۴/§۲۳) |
| `RefundServiceTest.php` | ۱۰ | بازپرداخت + رویداد معکوس در ledger |
| `RewardEngineTest.php` | ۵ | رفتار اصلی موتور پاداش |
| `RewardEngineSafetyTest.php` | ۹ | **فاز ۲/۴** — کسریِ نرخ، replay idempotency، نرخ بدون‌تصویب، first/repeat، معرف≠آپلاین، سقفِ پاداش/کفایت بودجه (OI-1)، **نسخه‌داریِ نرخ (OI-3, OI-5)** |
| `ReconcileLedgerTest.php` | ۷ | **فاز ۵** — `reconcile:ledger` (OI-4 / §۲۳-۲۲): درفت report/fix، ایدمپوتانس `--fix`، scope `--user`، خروجی `--json`، tolerance، خالی بودن DB، بیلانس منفی |
| `NetworkStructureTest.php` | ۱۸ | **فاز ۷/۸** — OI-5 / §۱۲: ۱۰ ساختار ثبت‌شده، فقط ۱ فعال، resolve همه ۱۰ slug + fallback، ۹ skeleton zero-bonuses، upline walk، binary interface |
| `PeriodicRewardTest.php` | ۷ | OI-6 — پاداش‌های دوره‌ای: sweep idempotent، lock، unique، daily/weekly |
| `RateLimitTest.php` | ۲ | OI-10 — rate limiting: rapid checkout 429، group backstop |
| `TransferTest.php` | ۵ | OI-7 — انتقال کیف‌پول + rate limit transfer |
| `SecurityHeadersTest.php` | ۳ | OI-11 — security headers روی web + api، HSTS absent in dev |
| `ConcurrentRewardTest.php` | ۶ | **فاز ۹** — OI-8 / §۲۳-۱۷: idempotent replay، overdraw guard، ShouldBeUnique contract |
| `AuditLogTest.php` | ۱۰ | **فاز ۱۰** — audit trail: user created/updated/deleted، append-only، non-sensitive skip، IP/UA capture، static log helper |
| `AuditLogFinancialTest.php` | ۶ | **فاز ۱۱** — audit رویدادهای مالی (OI-11 ادامه / §۲۳): `transfer.completed` در تراکنش، `transfer.replayed` (no ledger)، `rate.created`/`rate.updated` (old/new) / `rate.deactivated` — actor + snapshots |
| `AuditLogAdminBrowseTest.php` | ۹ | **فاز ۱۱** — `GET /admin/audit-logs`: guest redirect، non-admin 403، فهرست admin، فیلتر action/user/subject/date-range، ورودی نامعتبر 422، pagination |

### Feature — خریدار/فروشنده — `tests/Feature` (۴۱)
| فایل | تست‌ها | هدف |
|---|---|---|
| `StorefrontTest.php` | ۱۲ | storefront خرید |
| `SellerProductCrudTest.php` | ۱۲ | CRUD محصول فروشنده |
| `SellerProductShowTest.php` | ۶ | نمایش محصول فروشنده |
| `ProfileTest.php` | ۵ | پروفایل |
| `ReferralTest.php` | ۵ | معرفی |
| `ExampleTest.php` | ۱ | health |

### Feature — API v1 — `tests/Feature/Api` (۳۳)
| فایل | تست‌ها | هدف |
|---|---|---|
| `Api/AuthTest.php` | ۸ | register/login/me/logout (Sanctum) |
| `Api/ProductTest.php` | ۱۰ | لیست/جزئیات/فیلتر/صفحه‌بندی محصول |
| `Api/RewardTest.php` | ۹ | `GET /rewards`، `summary`، فیلتر/صفحه‌بندی |
| `Api/ReferralTest.php` | ۶ | `GET /referral` |

### Feature — Auth (Breeze, web) — `tests/Feature/Auth` (۱۸)
`AuthenticationTest` (۴) · `RegistrationTest` (۲) · `EmailVerificationTest` (۳) · `PasswordResetTest` (۴) · `PasswordConfirmationTest` (۳) · `PasswordUpdateTest` (۲)

> جمع‌بندی: ۲۳ (Unit) + ۱۳۷ (Financial) + ۴۱ (Buyer/Seller) + ۳۳ (API) + ۱۸ (Auth) = **۲۵۲**.

## 4) نقشه‌ی «مطلوب ← تست» (گزینه‌های §۲۳)
| گزینه | تست سبز |
|---|---|
| §۱۴-۱۳ idempotency | `FinancialSafetyTest`, `WalletLedgerTest`, `RewardEngineSafetyTest::test_replayed_order_does_not_double_credit` |
| §۱۴-۱۴ دقت اعشاری (کسریِ نرخ) | `MoneyMathTest`, `RewardEngineSafetyTest::test_fractional_rate_is_applied_exactly_not_truncated` |
| §۱۴-۱۵/۲۰ دفترکل append-only + رویداد معکوس | `WalletLedgerTest`, `RefundServiceTest` |
| §۱۴-۹ نسخه‌داریِ نرخ با تاریخِ اثر | `RewardEngineSafetyTest::test_active_rate_version_overrides_legacy_setting_and_is_stamped`, `test_only_one_rate_version_can_be_active` |
| §۲۳-۱۵ بازتولید سفارش تکراری | `RewardEngineSafetyTest::test_replayed_order_does_not_double_credit` |
| §۲۳-۲۲ مغایرت دفترکل (reconcile ledger ↔ balance) | `ReconcileLedgerTest` (۷ تست) |
| §۱۳.۱ نرخ‌های بدون‌تصویب | `RewardEngineSafetyTest::test_unapproved_rates_credit_nothing` |
| §۱۶ معرف ≠ آپلاین | `RewardEngineSafetyTest::test_referral_bonus_credited_to_distinct_referrer` |
| §۱۲ ساختارهای شبکه‌ای (registry) | `NetworkStructureTest` (۱۸ تست) |
| §۲۳-۱۷ race-condition (queue/lock) | `ConcurrentRewardTest` (۶ تست) |
| §۲۳-۱۲/۱۳ ضدتقلب (خودخرید/وابسته) | `RewardEngineSafetyTest::test_self_referral_is_flagged_suspicious_and_credits_nothing` |

## 5) پایداری سوت (مهم)
- سوت در اجرای عادی **سبز** است (۲۵۲ تست، ۷۶۴ assertion).
- ⚠️ **OI-18 (کرشِ native / segfault):** تحت بارِ کاملِ سوت در ویندوز/Laragon گاهی کرشِ native PHP/CLI (`0xC0000005`) رخ می‌دهد — **ناکامِ منطقی نیست** (در اجراهای موفق: ۲۵۲/۲۵۲ سبز با ۷۶۴ assertion). در **هر دو بیلد** 8.3.33 و 8.3.36؛ تک‌فایل‌ها سبز؛ `phpunit.xml` از `:memory:`+`array`+`sync` استفاده می‌کند (پس مسئله‌ی فایل-I/O نیست). `--process-isolation` **حلش نمی‌کند** (آزموده شد؛ ۴ کرشِ child-process + ۱۳× کندتر). راه‌حل قطعی: CI روی لینوکس. جزئیات در `OPEN_ISSUES.md`.

## 6) اصول نوشتن تست جدید
- پول فقط با `App\Support\MoneyMath` (bcmath) — `float` در ادعا اجتناب کنید؛ مقادیر `decimal` را با `assertSame(7.00, (float)$x->amount)` یا رشته‌ی دقیق مقایسه کنید.
- برای اثر مالی، `queue=sync` است؛ پس بلافاصله پس از `processOrder()` روی `payout_ledger` ادعا کنید.
- `RefreshDatabase` + `User::factory()` برای ایزوله‌سازی؛ `Setting::set(...)` برای نرخ‌ها.
- هر سناریوی مالی جدید باید: idempotency، دقت اعشاری، و «بدون‌تصویب = بدون پرداخت» را پوشش دهد.
