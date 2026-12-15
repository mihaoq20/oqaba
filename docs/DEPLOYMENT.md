# DEPLOYMENT — عُقابا (OQABA)

راهنمایِ راه‌اندازی و استقرار — **بر اساس فایل‌های واقعیِ دیسک** (`composer.json`، `.env.example`، `routes/*`، `bootstrap/app.php`).

## 1) نسخه‌های واقعی (از `composer.json`)
| بسته | نسخه |
|---|---|
| Laravel Framework | `^13.17` (Laravel **13**) |
| PHP | `^8.3` (محیط: 8.3.36) |
| Sanctum | `^4.5` |
| Predis | `^3.8` |
| PHPUnit (dev) | `^12.5` |
| Breeze | `^2.4` |
| ابزار dev | `pao`, `pail`, `pint` |

## 2) پیش‌نیازها
- PHP 8.3 با اکستنشن‌های: `pdo_sqlite` (dev) / `pdo_mysql` (prod)، `bcmath` (ضروری — `MoneyMath` از `bcadd/...` استفاده می‌کند)، `mbstring`، `intl`.
- Composer 2
- (dev) Node/npm برای buildِ Vite (اختیاری اگر فقط API)

## 3) نصب (Laragon / dev)
```bash
composer setup            # install + copy .env + key:generate + migrate + npm install/build
php artisan dev            # سرور + queue + log (Laravel 13) — یا: php artisan serve
```
> `.env.example` از پیش: `APP_ENV=local`، `DB_CONNECTION=sqlite`، `SESSION/CACHE/QUEUE=database`، `MAIL_MAILER=log`.

## 4) تنظیمات کلیدی (`.env`)
| key | dev (فعلی) | production (پیشنهاد) |
|---|---|---|
| `APP_ENV` | `local` | `production` |
| `APP_DEBUG` | `true` | **`false`** |
| `APP_KEY` | (generate) | (generate) |
| `DB_CONNECTION` | `sqlite` | **`mysql`** (+ `DB_HOST/PORT/DATABASE/USERNAME/PASSWORD`) |
| `QUEUE_CONNECTION` | `database` (sync در تست) | **`redis`** یا `database` + worker |
| `CACHE_STORE` | `database` | **`redis`** یا `database` |
| `SESSION_DRIVER` | `database` | **`redis`** یا `database` |
| `MAIL_MAILER` | `log` | **`smtp`** (ارسی واقعی) |
| `REDIS_CLIENT` | `predis` | `predis` (یا `phpredis`) |
| `BCRYPT_ROUNDS` | `12` | `12` |

> ⚠️ **bcmath**: اگر اکستنشن `bcmath` فعال نباشد، `MoneyMath` (که با `bcadd/bcmul/bcdiv` کار می‌کند) خطا می‌دهد. در هر محیط production حتماً فعال است.

## 5) مقایسه‌ی محیط‌ها
| بُعد | dev (Laragon) | test | production |
|---|---|---|---|
| DB | SQLite | SQLite (`RefreshDatabase`) | MySQL |
| Queue | `sync` / `database` | `sync` (تست‌ها) | `redis`/`database` + worker |
| Cache | database | database | redis |
| Mail | log | log | smtp |
| `APP_DEBUG` | true | true | **false** |
| Job `ProcessReward` | هم‌زمان اجرا | هم‌زمان اجرا (sync) | در صف (queued) — به‌ازای تکرار webhook امن (idempotency) |

## 6) مایگریشن و seed
```bash
php artisan migrate --force
php artisan db:seed            # اگر seeder تعریف شده باشد (database/seeders)
```
- ساختار جداول مالی: `payout_ledger`، `referrals`، `binary_tree`، `vendor_commissions`، `withdrawals`، `settings` (از `AGENT_PROGRESS.md`).
- `settings` (مودل `Setting`) منبعِ نرخ‌هاست؛ پیش از production حتماً نرخ‌های معتبر seed/تنظیم شود (وگرنه پیش‌فرض = **صفر**، مطابق §۱۳.۱).

## 7) اجرای queue worker (production)
```bash
php artisan queue:work redis --tries=3 --backoff=10
# یا با Laravel Octane / supervisor برای ماندگاری
```
- `ProcessReward` از `ShouldQueue` پیروی می‌کند؛ با idempotency key در `payout_ledger` ایمن است.

## 8) تست قبل از استقرار
```bash
composer test            # config:clear + artisan test  (باید سبز: ۱۷۶ تست)
```
> ⚠️ **OI-18 (کرشِ native / segfault):** تحت بارِ کاملِ سوت در ویندوز/Laragon گاهی کرشِ native PHP/CLI (`0xC0000005`) رخ می‌دهد — **ناکامِ منطقی نیست** (در اجراهای موفق: ۱۷۶/۱۷۶ سبز با ۴۹۵ assertion). `--process-isolation` **حلش نمی‌کند** (آزموده شد؛ ۴ کرشِ child-process + ۱۳× کندتر). برای CI/ردّیابی قطعی روی **لینوکس** اجرا کنید. جزئیات در `OPEN_ISSUES.md#OI-18`.

## 9) چک‌لیستِ استقرارِ production
- [ ] `APP_DEBUG=false`، `APP_ENV=production`
- [ ] `DB_*` → MySQL واقعی + `php artisan migrate --force`
- [ ] `APP_KEY` جدید
- [ ] Queue: worker فعال (supervisor/systemd) + `redis`/`database`
- [ ] Cache/Session: redis یا database
- [ ] Mail: smtp
- [ ] bcmath فعال
- [ ] `composer test` سبز (با درنظرگرفتن OI-18)
- [ ] **امنیت** (از `SECURITY.md`): rate-limit API، record-scope API، CORS/HSTS، لاگ‌گیری امنیتی
