# ROADMAP — عُقابا (نقشه‌ی راهِ فازهای بعدی)

> سندِ مرجعِ «چه کارهایی مانده و به چه ترتیب». هر کار به **OI** (در `OPEN_ISSUES.md`) و **بندِ §** (در `REQUIREMENTS_TRACEABILITY.md`) پیوند دارد. هر آیتم «مُکَمَّل» = کد + تستِ سبز + سند (سیاست §۲۶).

---

## وضعیتِ فعلی (پایانِ فاز ۸)
| محوره | وضعیت |
|---|---|
| هسته‌ی ایمنی مالی (فاز ۱) | ✅ کامل + تست‌شده (idempotency · ledger · append-only · unapproved rate=0) |
| دقتِ اعشاریِ نرخ (فاز ۲) | ✅ کامل + ۵ تستِ رگرسیون |
| مستندات §۲۶ + ریشه‌یابی OI-18 (فاز ۳) | ✅ |
| Budget/cap + reconcile (فاز ۴/۵) | ✅ OI-1 + OI-4 — ۱۰ تست |
| نسخه‌داریِ نرخ (فاز ۶) | ✅ OI-3 — `RateVersion` + `RateResolverService` + admin CRUD + ۲ تست |
| ساختارهای شبکه‌ای (فاز ۷) | ✅ OI-5 — registry ۱۰ ساختار + interface + **۱۰ skeleton** + ۱۸ تست |
| امنیت + تمیزی DB (فاز ۸) | ✅ OI-11 (SecurityHeaders) + OI-16/17 (migration) + ۳ تست |
| سوت تست | ✅ **۲۵۲/۲۵۲** (۷۶۴ assertion؛ کرشِ native → OI-18؛ CI لینوکس راه‌حلِ قطعی) |

---

## فاز ۴ — تکمیلِ ایمنی مالی (اولویت ۱)
> حساس‌ترین بخش (حرکتِ پولِ MLM). کاملاً قابلِ تست؛ **بدون وابستگی به تصمیمِ مالک**.

| # | کار | OI / § | خروجی | تست / معیارِ پذیرش |
|---|---|---|---|---|
| 4.1 | **Budget/cap guard** در `RewardEngineService` (سقف + کفایت بودجه) | OI-1 / §۲۳-۱۸,۱۹ | ✅ `creditCapped` — clamp به حجمِ سفارش (پیش‌فرض ۱۰۰٪) | ✅ `test_per_order_payout_cannot_exceed_volume_cap` |
| 4.2 | **`reconcile:ledger`** — مغایرت `payout_ledger` ↔ `users.balance` | OI-4 / §۲۳-۲۲ | ✅ `php artisan reconcile:ledger` (report/fix + `--user`/`--tolerance`/`--json`، exit 0/1) | ✅ `ReconcileLedgerTest` (۷ تست) — درفت گزارش/رفع + ایدمپوتانس `--fix` |
| 4.3 | **انتقالِ کیف‌پولِ کاربر‌به‌کاربر** با اعتبارسنجی + ledger | OI-7 / §۲۳-۲۱, §۱۴-۱۷ | ✅ `TransferService` + `TransferController` (lock + guard + idempotency) | ✅ `TransferTest` (۵ تست) |
| 4.4 | **نسخه‌داریِ نرخ با تاریخِ اثر** | OI-3, OI-5 / §۱۴-۹ | ✅ `RateVersion` + `RateResolverService` + `RateVersionController` (admin CRUD) | ✅ engine از versionِ فعال می‌خواند؛ ledger `rule_version` stamp؛ admin create/update/activate |
| 4.5 | تمیزی: ابعاد `payout_ledger.amount`(14→15) + کامنتِ فرسوده | OI-16, OI-17 | ✅ migration `2026_12_13_000004` — SQLite سبز (test suite) | ✅ migrate سبز؛ کامنت‌ها صحت دارد |

## فاز ۵ — شبکه‌سازی + ضدتقلب (اولویت ۱/۲)
| # | کار | OI / § | خروجی |
|---|---|---|---|
| 5.1 | **ضدتقلبِ حداقلی**: خودخرید / حسابِ وابسته + flag سفارش | OI-2 / §۲۱, §۲۳-۱۲,۱۳ | ✅ `FraudCheckService` (suppress + flag) | ✅ `RewardEngineSafetyTest` (self-referral test) |
| 5.2 | **registry ساختارهایِ شبکه‌ای** (۱۰ ساختار، تنظیماتِ مستقل) | OI-5 / §۱۲ | ✅ registry + `NetworkStructureInterface` + `StructureResolverService` + **۱۰ skeleton** | ✅ `NetworkStructureTest` (۱۸ تست) |
| 5.3 | **پاداش‌هایِ دوره‌ای** (روز/هفته/ماه + سقف) | OI-6 | ✅ `PeriodicRewardService` + `rewards:periodic` command | ✅ `PeriodicRewardTest` (۷ تست) |

## فاز ۶ — زیرساخت و مقیاس‌پذیری (اولویت ۲)
| # | کار | OI / § | خروجی |
|---|---|---|---|
| 6.1 | **Redis/queue واقعی** + تستِ race-condition | OI-8 / §۲۳-۱۷ | ✅ `ShouldBeUnique` (uniqueId=idempotencyKey) + `lockForUpdate` + `ConcurrentRewardTest` (۶ تست) | ✅ idempotent replay guard + overdraw guard + ShouldBeUnique contract |
| 6.2 | **Rate-limit روی API** (گروه `v1`) | OI-10 | ✅ limiters `auth`/`transfer`/`rewards` + group `api` + `RateLimitTest` (۲ تست) |
| 6.3 | **Git + CI روی لینوکس** ← بسته‌کردن ردّیابیِ OI-18 | OI-15, OI-18 | ✅ (محلّی) مخزنِ git + `.gitignore` + **`.github/workflows/ci.yml`** (GitHub Actions: PHP 8.3، `composer audit` + `artisan test`) + commit `0321f8f` | ⏳ remote GitHub (تصمیمِ مالک) → سپس CI لینوکس = بسته‌شدنِ OI-18 |
| 6.4 | **امنیت**: `composer audit`، CORS/HSTS، لاگِ امنیتی | OI-11 | ✅ `SecurityHeadersMiddleware` + `composer audit` script + `SecurityHeadersTest` (۳ تست) + **audit log** (فاز ۱۰: `AuditLog` model + `UserObserver` + `AuditLogTest` ۱۰ تست + `config/cors.php`) + **فاز ۱۱: audit رویدادهای مالی** (`transfer.completed`/`transfer.replayed` + `rate.created`/`rate.updated`/`rate.deactivated`) + **مرور admin** (`AuditLogController` + `AuditLogAdminBrowseTest` ۹ تست + `AuditLogFinancialTest` ۶ تست) + رفع باگ `effective_from` در `RateVersionController` |

## فاز ۷ — در انتظارِ تصمیمِ مالک (BLOCKED)
| # | کار | OI | نیاز |
|---|---|---|---|
| 7.1 | نرخ‌هایِ مصوب | OI-13 | تأییدِ عددِ نرخ‌ها (§۱۳.۱) |
| 7.2 | درگاهِ واقعی / USDT | OI-14 | انتخاب + کلیدِ API |
| 7.3 | مهاجرتِ DB از SQLite | OI-9 | انتخابِ DB + منابع |
| 7.4 | PWA / موبایل | OI-12 | تأیید |

## 🔄 مداوم
- تطبیقِ UI/UX با هویتِ بصریِ §۱۹.
- هر تغییر → `CHANGELOG.md` + بندِ مربوطه در `docs/*` (سیاست §۲۶).

---
## معیارِ «مُکَمَّل» برای هر آیتم
1. کدِ مطابقِ الگویِ موجودِ پروژه (بافتِ همان فایل).
2. **تست** سبز (Feature/Unit) — **cover-up ممنوع**.
3. به‌روزرسانیِ `CHANGELOG.md` + بندِ مربوطه در `docs/*`.
4. بسته‌شدنِ OI مرتبط در `OPEN_ISSUES.md` + علامت ✅ در `REQUIREMENTS_TRACEABILITY.md`.

> **توصیه‌ی شروع:** فاز ۴ به‌ترتیبِ 4.1 ← 4.2 ← 4.3 (حرکتِ پولِ حساس، همه قابلِ تستِ مستقل).