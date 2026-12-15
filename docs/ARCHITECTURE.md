# ARCHITECTURE — عُقابا

## لایه‌بندی (Laravel 13)

```
HTTP (Controller / API)
   │
   ▼
Services (تک‌مسئوله، تست‌پذیر)
   │  BinaryTreeService · RewardEngineService · OrderRefundService
   │  ReferralService · VendorCommissionService · VendorWalletService
   ▼
Models + Migrations (منبع حقیقت DB)
   │
   ▼
Jobs (ProcessReward — queueable، idempotent)
   │
   ▼
MoneyMath (bcmath — همه‌ی ریاضی پول)
```

## جریان مالی اصلی (Order paid)

```
payment_status → paid
   └─► OrderObserver::updated()          (gate: wasChanged)
         └─► RewardEngineService::processOrder()
               ├─► BinaryTreeService::place()     (جایگذاری در inlay، root اگر بدون اسپانسر)
               ├─► BinaryTreeService::addVolume() (به‌روزرسانی حجم زنجیره — pro-rata)
               │       └─ pairBonusDelta / balanceBonusDelta
               ├─► sponsor_bonus / depth_bonus (upline)
               ├─► first_purchase / repeat_purchase (buyer)
               ├─► referral_bonus (معرف متمایز از اسپانسر)
               └─► processCredit() → dispatch ProcessReward
                         └─► DB::transaction + lockForUpdate
                               ├─ PayoutLedger (append-only, idempotency_key UNIQUE)
                               ├─ users.balance = bcmath add
                               └─ Reward (append-only history)
```

**بازپرداخت (معکوس):**
```
OrderRefundService::refund()/partial()
   ├─ درِ وضعیت: paid | partially_refunded  (گارد idempotency برای replay)
   ├─ بازپرداخت به buyer (ProcessReward type=refund)
   └─ کسر به‌تدریج (pro-rata) از: sponsor → upline → buyer → referral
        (سقف = مبلغ اصلی هر پاداش — add به‌جای sub برای جلوگیری از over-refund)
```

## اجزای کلیدی

| لایه | فایل | نقش |
|---|---|---|
| Observer | `app/Observers/OrderObserver.php` | درِ تغییر `payment_status` |
| Service | `app/Services/RewardEngineService.php` | محاسبه پاداش‌ها (بcmath) |
| Service | `app/Services/BinaryTreeService.php` | درخت دودویی، حجم، deltaها |
| Service | `app/Services/OrderRefundService.php` | بازپرداخت کامل/جزئی + معکوس |
| Service | `app/Services/VendorWalletService.php` | برداشت فروشنده |
| Job | `app/Jobs/ProcessReward.php` | ثبت ledger + اعتبار balance (اتوماتیکی) |
| Support | `app/Support/MoneyMath.php` | add/sub/mul/div/percent/normalize (bcmath) |
| Middleware | `app/Http/Middleware/RoleMiddleware.php` | `role:admin,...` |
| Controller | `app/Http/Controllers/CheckoutController.php` | تسویه + پرداخت آزمایشی |
| Controller | `app/Http/Controllers/Admin/...` | پنل مدیر (User, Product, Setting, Reward, Brand, Category, Vendor) |
| Controller | `app/Http/Controllers/Seller/...` | پنل فروشنده (Product, Dashboard, Commission) |
| Controller | `app/Http/Controllers/ReferralController.php` | پذیرش معرف |
| Trait | `app/Http/Controllers/Concerns/DeletesPublicFiles.php` | حذف امن فایل (retry در ویندوز) |

## اصول معماری ثبت‌شده

1. **Single source of truth:** `payout_ledger` برای اعتبارها، `orders.refunded_amount` برای بازپرداخت، `binary_tree` برای جایگاه/حجم. `users.balance` فقط cache قابل بازسازی از ledger است.
2. **Append-only:** هیچ سطر مالی ویرایش/حذف نمی‌شود؛ اصلاح = رویداد معکوس با `reversal_of`.
3. **Idempotency:** کلید دترمینیستیک `reward:{order}:{user}:{type}` + UNIQUE در DB (دو لایه).
4. **No float:** همه‌ی عملیات پول از `MoneyMath` (bcmath، scale 2، ROUND_HALF_UP).
5. **Rate from settings:** همه‌ی نرخ‌ها از `settings` با پیش‌فرض صفر (§۱۳.۱).
6. **Queue-first:** اعتباردهی از طریق `ProcessReward` (retry=3, backoff 1/2/4) — در production با ریزرکس.

## نقاط توسعه (باز)

- ۷ ساختار دیگر (§۱۲) — matrix, xplan, genealogy, hybrid, double_binary, cyclical, star — registered but no service class (resolver falls back to binary).
- anti-fraud guard در `processOrder` (OI-2).
- reconcile command ledger↔balance (OI-4).
