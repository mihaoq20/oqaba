# SECURITY — عُقابا (OQABA)

معماری امنیتیِ فعلی — **بر اساس فایل‌های واقعیِ دیسک** (`bootstrap/app.php`، `routes/api.php`، `routes/web.php`، `routes/auth.php`، `app/Http/Middleware/RoleMiddleware.php`، `app/Http/Requests/Auth/LoginRequest.php`).

> ⚠️ این سند صرفاً **وضعیتِ فعلی** را مستند می‌کند (چه چیزی همین حالا فعال است) و در انتها **کسرات** را صریح می‌نویسد. چیزهایی که هنوز پیاده‌سازی نشده‌اند، به‌عنوان «فعال» معرفی **نمی‌شوند**.

## 1) احراز هویت (Authentication)
| سطح | مکانیزم | منبع |
|---|---|---|
| **API v1** | Sanctum — **Bearer token** (`auth:sanctum`)؛ stateless | `routes/api.php` |
| **Web** | Session (Breeze) — `auth` middleware | `routes/web.php`, `routes/auth.php` |
| **پاسورد** | bcrypt — `BCRYPT_ROUNDS=12` | `.env.example` |
| **ثبت‌نام/ورود** | `RegisteredUserController` / `AuthenticatedSessionController` (Breeze) | `app/Http/Controllers/Auth/…` |

نکات:
- API کاملاً **stateless** است: نه `statefulApi()` فعال است، نه CSRF برای endpointهای API اعمال می‌شود (طبیعی برای token API).
- `routes/api.php` همه‌ی مسیرها را زیر پیشوند `v1` قرار داده؛ مسیرهای عمومی: `auth/register`، `auth/login`، `catalog/*`، `products*`.

## 2) مجوزها / نقش‌ها (Authorization)
- **یک** middleware سفارشی: `RoleMiddleware` (alias: `role`) — `app/Http/Middleware/RoleMiddleware.php`.
  - بدون کاربر → redirect به `login`.
  - با کاربر ولی بدون نقش → `403` (`$user->hasAnyRole($roles)`).
- استفاده در web (مربوط به نقش‌ها):
  - `admin.*` → `middleware(['auth', 'role:admin'])`
  - `seller.*` → `middleware(['auth', 'role:seller'])`
- نقش‌های مشاهده‌شده: `admin`، `seller` (و چک‌های `isAdmin()/isSeller()/isPartner()` در روت `dashboard`).
- **API در حال حاضر بدون نقش‌بندیِ جداگانه** است — همه‌ی endpointهای `auth:sanctum` به «خودِ کاربرِ caller» محدود می‌شوند (محدودسازی record-scope باید در controller باشد؛ برای `GET /rewards`، `orders`، `profile` تأیید scope الزامی است).

## 3) محدودسازی نرخ (Rate limiting) — وضعیتِ واقعی
| مکان | محدودیت | منبع |
|---|---|---|
| **ورود (Web)** | **۵ تلاش** (کلید: email + IP) | `LoginRequest::ensureIsNotRateLimited()` |
| **verify-email** | `throttle:6,1` | `routes/auth.php` |
| **ارسال مجدد ایمیل تأیید** | `throttle:6,1` | `routes/auth.php` |
| **API** | ⚠️ **هیچ rate-limiter سفارشی‌ای فعال نیست** | `routes/api.php` |

> این یک **کسرت واقعی** است (OI-10 مربوط به rate-limit API در `OPEN_ISSUES.md` را ببینید). `bootstrap/app.php` هیچ `throttle` یا `statefulApi()` ندارد و `AppServiceProvider` تعریف `RateLimiter::for(...)` ندارد.

## 4) مدیریت خطا و پاسخ‌های JSON
- `bootstrap/app.php`: پاسخ‌های JSON برای `api/*` یا هر request که `expectsJson()` را بدهد.
- سلامت سرویس: `GET /up` (Laravel 11+ health route).

## 5) محافظت‌های ورودی / اعتبارسنجی
- فرم‌ریکوئست‌های Breeze + `App\Http\Requests\Auth\LoginRequest` (اعتبارسنجی email/password).
- اعتبارسنجی در controllerها برای ورودی‌های فرم (پروفایل، سبد، چک‌اوت) — جزئیات در `app/Http/Requests` و controllerها.
- پول فقط از طریق `App\Support\MoneyMath` (bcmath) — جلوگیری از خطای اعشاری (§۱۴-۱۴).

## 6) امنیت مالی (محوری) — پیاده‌سازی‌شده
| کنترل | پیاده‌سازی |
|---|---|
| **Idempotency** (§۱۴-۱۳/§۲۳-۱۵) | `ProcessReward` با `idempotency_key` یکتا در `payout_ledger` (duplicate = no-op) |
| **دقت اعشاری** (§۱۴-۱۴) | `MoneyMath` (bcmath) + `rate()` بدون truncation |
| **دفترکل append-only** (§۱۴-۱۵/§۲۰) | `payout_ledger` منبعِ حقیقت؛ رویداد معکوس بازپرداخت ثبت می‌شود |
| **نرخِ بدون‌تصویب** (§۱۳.۱) | نرخ صفر/غیرموجود → پرداخت صفر (تست‌شده) |
| **سقفِ پاداش / کفایت بودجه** (§۲۳-۱۸/۱۹) | `RewardEngineService::creditCapped` — سقفِ پرداختِ هر سفارش ≤ `final_amount` (OI-1 ✅) |

## 7) کسرات امنیتیِ شناخته‌شده (صریح)
- ⚠️ **بدون rate-limit در API** (فقط login throttled است). → OI-10.
- ⚠️ **record-scope در API**: اطمینان از اینکه کاربر فقط رکوردهای خود را می‌بیند (`orders`، `rewards`، `cart`، `profile`) — تأیید در هر controller الزامی است.
- ⚠️ **حذف/تغییر حساس**: `DELETE /profile` و `admin` (حذف کاربر، تغییر نقش، تصویب vendor) باید با بررسی دقیق scope + لاگ‌گیری امنیتی (در حال حاضر لاگ‌ امنیتیِ متمرکز تعریف‌شده نمی‌بینم).
- ⚠️ **CORS / HSTS / rate-limit خروجی**: نیازمند تنظیم در `config/cors.php` + سرور (برای production) — در env فعلی (local/dev) قابل مشاهده نیست.
- ⚠️ **CSRF** فقط برای Web (session) فعال است؛ API token-stateless این نیاز را ندارد.

## 8) چک‌لیستِ امنیتیِ قبل از production
- [ ] افزودن rate-limiter به API (مثلاً `throttle` روی گروه `v1`).
- [ ] بررسی/مستندسازی record-scope همه‌ی endpointهای API.
- [ ] سیاست CORS + headerهای امنیتی (HSTS, CSP, frame).
- [ ] لاگ‌گیری امنیتی (تلاش‌های ورود ناموفق، تغییر نقش، تصویب vendor).
- [ ] `APP_DEBUG=false` در production.
- [ ] محدودسازی دسترسی `admin`/`seller` به IP/VPN (در صورت نیاز).
