# REQUIREMENTS TRACEABILITY — عُقابا (OQABA)

نگاشت «الزامِ master prompt (§) ← پوششِ تست/کد واقعی».
فقط فایل‌هایی که **مستقیم از دیسک** تأیید شده‌اند ذکر شده‌اند. وضعیت: ✅ پوشش‌شده (تست سبز) · 🟨 کد هست، پوششِ تستِ مستقیمِ محدود · ⬜ باز (OI).

## 1) ایمنی مالی (هسته)

| الزام | پوشش | وضعیت |
|---|---|---|
| **§۱۳.۱** — نرخ‌ها بدون‌تصویب پیش‌فرض (پرداخت صفر) | `RewardEngineSafetyTest::test_unapproved_rates_credit_nothing` | ✅ |
| **§۱۴-۱۳** — Idempotency (یک پرداختِ تکراری) | `WalletLedgerTest` (۲۲)، `FinancialSafetyTest` (۱۸)، `RewardEngineSafetyTest::test_replayed_order_does_not_double_credit` | ✅ |
| **§۱۴-۱۴** — دقت اعشاری (کسریِ نرخ، بدون float) | `MoneyMathTest` (۱۰)، `RewardEngineSafetyTest::test_fractional_rate_is_applied_exactly_not_truncated` | ✅ |
| **§۱۴-۱۵** — دفترکل append-only (`payout_ledger` منبعِ حقیقت) | `WalletLedgerTest` (۲۲) | ✅ |
| **§۱۶** — معرف ≠ آپلاین (referral bonus) | `RewardEngineSafetyTest::test_referral_bonus_credited_to_distinct_referrer` | ✅ |

## 2) خرید و فروش (storefront / seller / API)

| الزام | پوشش (تست) | پوشش (کد) | وضعیت |
|---|---|---|---|
| **§۱۵** — storefront + خرید | `StorefrontTest` (۱۲)، `SellerProductCrudTest` (۱۲)، `SellerProductShowTest` (۶)، `Api/ProductTest` (۱۰) | `StoreController`, `Seller/ProductController`, `Api/ProductController` | ✅ |
| **§۱۵** — سبد و چک‌اوت | (خارج از سوتِ فعلی — چک‌شده در جریانِ خرید) | `CartController` (web+api)، `CheckoutController` (web+api) | 🟨 |
| **§۱۵** — API auth | `Api/AuthTest` (۸) | `Api/AuthController` (Sanctum) | ✅ |
| **§۱۵** — پروفایل / معرفی (API) | `Api/ReferralTest` (۶)، `ProfileTest` (۵) | `Api/ProfileController`, `Api/ReferralController`, `ReferralController` | ✅ |

## 3) پاداش‌ها

| الزام | پوشش (تست) | پوشش (کد) | وضعیت |
|---|---|---|---|
| — موتور پاداش | `RewardEngineTest` (۵)، `RewardEngineSafetyTest` (۹) | `RewardEngineService` + `BinaryTreeService` + `ProcessReward` + `RateResolverService` | ✅ |
| **§۱۵** — history/summary پاداش | `Api/RewardTest` (۹) | `Api/RewardController` (index/summary) | ✅ |
| **§۲۰** — معکوس‌سازی بازپرداخت (رویداد معکوس) | `RefundServiceTest` (۱۰) | `OrderRefundService` + `OrderObserver` | ✅ |

## 4) چند‌فروشنده / وندور (multi-vendor)

| الزام | پوشش (تست) | پوشش (کد) | وضعیت |
|---|---|---|---|
| **§۲۲** — onboarding & approve/reject vendor | (تستِ مستقیم جداگانه‌ای نمی‌بینم) | `Admin/VendorController` (approve/reject/withdrawals) | 🟨 |
| **§۲۲** — commission & withdraw | (تستِ مستقیم جداگانه‌ای نمی‌بینم) | `Seller/CommissionController`, `VendorCommissionService` | 🟨 |
| — مدیریت دسته/برند (admin) | (خارج از سوت) | `Admin/CategoryController`, `Admin/BrandController` | 🟨 |

## 5) گزینه‌های ایمنیِ مالی (فاز ۲/۳)

| الزام | پوشش | وضعیت |
|---|---|---|
| **§۱۴-۹** — نسخه‌داریِ نرخ با تاریخِ اثر (rate versioning) | `RewardEngineSafetyTest::test_active_rate_version_overrides_legacy_setting_and_is_stamped`, `test_only_one_rate_version_can_be_active` | ✅ OI-3, OI-5 |
| **§۲۳-۱۵** — replay/تکرارِ webhook (idempotency) | `RewardEngineSafetyTest::test_replayed_order_does_not_double_credit` | ✅ |
| **§۲۳-۱۶** — budget/cap guard | ✅ `RewardEngineService::creditCapped` (سقف ≤ `final_amount`) | ✅ OI-1 |
| **§۲۳-۲۲** — مغایرت دفترکل (reconcile `payout_ledger` ↔ `users.balance`) | `ReconcileLedgerTest` (۷ تست) + `php artisan reconcile:ledger` (`--fix`/`--user`/`--tolerance`/`--json`، exit 0/1) | ✅ OI-4 |
| **§۲۱** — anti-fraud (self-purchase) | ✅ `FraudCheckService` (suppress + flag) + `RewardEngineSafetyTest` | ✅ OI-2 |

## 6) زیرساخت / Dev (master prompt)

| الزام | پوشش | وضعیت |
|---|---|---|
| — چارچوب تست (PHPUnit/Laravel) | سوتِ ۱۸۳‌تستی منطقی سبز (۵۲۴ assertion) | ✅ (کرشِ native نادر: OI-18) |
| — مستندسازی کامل §۲۶ | `TESTING.md` ✅ · `SECURITY.md` ✅ · `DECISION_REGISTER.md` ✅ · این فایل ✅ · `DEPLOYMENT.md` ✅ | ✅ |

## 7) خلاصه‌ی شکاف‌ها (gap)
- **🟨** multi-vendor / commission / category-brand: کد هست، اما **تستِ Featureِ مستقیم** ندارند → پوششِ تستِ پیشنهادی برای جلساتِ بعد.
- **🟨** checkout/cart: پوششِ تستِ اختصاصی ندارند (در جریانِ تست‌های خرید بررسی می‌شوند).
- **✅** budget/cap guard (§۲۳-16) — `RewardEngineService::creditCapped` (OI-1). **✅** anti-fraud (§۲۱) — `FraudCheckService` (OI-2).
- **✅** reconcile ledger↔balance (§۲۳-۲۲) — `php artisan reconcile:ledger` + `ReconcileLedgerTest` (OI-4).
- **✅** rate versioning (§۱۴-۹) — `RateVersion` + `RateResolverService` + `RateVersionController` (OI-3, OI-5).
- **✅** rate-limit API — OI-10 — `RateLimiter` (auth/transfer/rewards) + group `api` + `RateLimitTest` (۲ تست).
