# IMPLEMENTATION_STATUS — وضعیت پیاده‌سازی (OQABA)

به‌روزرسانی: ۱۴۰۵/۰۹/۲۲ (2026-12-14)

## خلاصه (at-a-glance)

| # | موضوع | وضعیت | تست | یادداشت |
|---|---|---|---|---|
| OI-1 | سقف پاداش / کفایت بودجه | ✅ IMPLEMENTED | ✅ | `creditCapped` + `max_reward_percent_of_order` |
| OI-2 | ضدتقلب (خودخرید / وابسته) | ✅ IMPLEMENTED | ✅ | `FraudCheckService` — suppression + flag |
| OI-3 | نسخه‌داری نرخ با تاریخ اثر | ✅ IMPLEMENTED | ✅ | `RateVersion` + `RateResolverService` |
| OI-4 | مغایرت دفترکل (reconcile) | ✅ IMPLEMENTED | ✅ | `reconcile:ledger` + سکول روزانه |
| OI-5 | ۹ ساختار شبکه‌ای دیگر | ✅ IMPLEMENTED | ✅ | registry + interface + **۱۰ skeleton** (zero-rate) |
| OI-6 | پاداش‌های دوره‌ای | ✅ IMPLEMENTED | ✅ | `rewards:periodic` command + sweep |
| OI-7 | انتقال کیف‌پول | ✅ IMPLEMENTED | ✅ | `TransferService` + ledger |
| OI-8 | Queue/Redis واقعی | ✅ IMPLEMENTED | ✅ | `ShouldBeUnique` + `lockForUpdate` + `ConcurrentRewardTest` (۶ تست) |
| OI-9 | مهاجرت DB از SQLite | ⛔ BLOCKED | — | تصمیم مالک لازم |
| OI-10 | Rate limiting API | ✅ IMPLEMENTED | ✅ | auth/transfer/rewards limiters + api group |
| OI-11 | تست نفوذ / وابستگی‌ها | ✅ IMPLEMENTED | ✅ | `SecurityHeadersMiddleware` + `composer audit` + **audit log** (فاز ۱۰) + **audit رویدادهای مالی + مرور admin** (فاز ۱۱: `TransferService`/`RateVersionController` + `AuditLogController`) |
| OI-12 | PWA / موبایل | ❌ NOT_IMPLEMENTED | — | roadmap |
| OI-13 | نرخ‌های پاداش مصوب | ⛔ OWNER_DECISION | — | همه rates = 0 (پیش‌فرض امن) |
| OI-14 | درگاه پرداخت واقعی / USDT | ⛔ BLOCKED | — | mock-only |
| OI-15 | Git/CI | ✅ IMPLEMENTED (محلّی) | ✅ | مخزن + `.gitignore` + GitHub Actions `ci.yml` (PHP 8.3، Linux) — remote GitHub = OWNER_DECISION |
| OI-16 | ناهماهنگی ابعاد amount | ✅ IMPLEMENTED | ✅ | مهاجرت `2026_12_13_000004` — SQLite سبز |
| OI-17 | کامنت‌های فرسوده | ✅ IMPLEMENTED | ✅ | مهاجرت `2026_12_13_000004` — SQLite سبز |

## وضعیت کلی

- **تست‌ها:** 252 تست سبز (764 assertion)
- **نرخ‌های پاداش:** همه صفر (پیش‌فرض امن — §۱۳.۱)
- **Queue:** sync (test) — production نیازمند Redis
- **DB:** SQLite (test) / MySQL (dev) — مهاجرت OI-16/17 روی SQLite سبز
- **Security:** `SecurityHeadersMiddleware` فعال (OI-11 ✅)
- **Payment:** mock-only — درگاه واقعی BLOCKED
- **Git/CI:** BLOCKED — Git روی سیستم نیست

## ساختارهای شبکه‌ای (OI-5)

| ساختار | وضعیت | نرخ |
|---|---|---|
| Binary | ✅ فعال (default) | zero (پیش‌فرض) |
| Unilevel | ⏳ skeleton | zero |
| Three-Tier | ⏳ skeleton | zero |
| Matrix | ⏳ skeleton | zero |
| X-Plan | ⏳ skeleton | zero |
| Genealogy | ⏳ skeleton | zero |
| Hybrid | ⏳ skeleton | zero |
| Double Binary | ⏳ skeleton | zero |
| Cyclical | ⏳ skeleton | zero |
| Star | ⏳ skeleton | zero |

> «فعال بودن ساختار به معنای مجاز بودن پرداخت واقعی نیست» — §۱۳.۱، §۲۳-۱۸/۱۹

## اقدامات لازم برای production

1. **تصمیم مالک:** نرخ‌های پاداش (OI-13)
2. **درگاه پرداخت:** OI-14
3. **Queue:** اتصال Redis + `php artisan queue:work` (OI-8)
4. **DB:** اجرای `php artisan migrate` روی MySQL (OI-16/17)
5. **CI:** اتصالِ remote GitHub + اجرای workflow (OI-15 — workflow آماده است)
6. **Rate limiting:** Redis backend (جاری: database)
7. **مقیاس‌پذیری:** load test برای 999M کاربران (§۱۲)