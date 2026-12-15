# PROJECT_MASTER — عُقابا (OQABA)

**نوع پروژه:** بازارگاه چندفروشندگی با بازاریابی شبکه‌ای قابل تنظیم + سیستم پاداش ۲۱ نوع + کیف‌پول/دفترکل مالی.

## مأموریت (خلاصه ماسترپرامپت)
برسانی پروژه به «محصول کامل، پایدار، امن، قابل توسعه، قابل استفاده و آزمون‌شده» — بدون بازنویسی از صفر؛ حفظ کد سالم، اصلاح کد معیوب، پیاده‌سازی مصوبات، تست واقعی، گزارش شواهدمحور.

## نقش‌ها
مدیرکل، مدیر مالی، مدیر فروشندگان، مدیر بازاریابان، مدیر پشتیبانی، فروشنده، بازاریاب، Affiliate، معرف، مشتری، راهبر.
- هویت کاربری واحد؛ یک کاربر چند نقش (`users.role` + `user_role` pivot).
- فروشنده می‌تواند بازاریاب هم باشد (حسابداری مستقل).

## اصول مالی غیرقابل‌تخطی (مختصر — §۱۴)
1. پاداش فقط بر فروش واقعی واجد شرایط.
2. جذب عضو به‌تنهایی پاداش ندارد.
3. عضویت بازاریاب رایگان؛ خرید اجباری ندارد.
4. پاداش تا پایان مهلت مرجوعی معلق است.
5. دفترکل append-only؛ اصلاح با رویداد معکوس.
6. idempotency برای همه‌ی عملیات مالی.
7. ریاضی پول با bcmath/decimal — float ممنوع.
8. USDT و درگاه واقعی تا مجوز غیرفعال.

## ساختارهای شبکه‌ای (هدف: ۱۰ ساختار مستقل)
✅ Binary (پیاده) · ❌ Unilevel, Matrix, X-Plan, Genealogy, Three-Tier, Hybrid, Double Binary, Cyclical, Star

## ۲۱ نوع پاداش (آرایه‌ی ثابت `RewardEngineService::REWARD_TYPES`)
`pair_bonus`, `balance_bonus`, `sponsor_bonus`, `depth_bonus`, `direct_sales_bonus`, `team_bonus`, `volume_bonus`, `referral_bonus`, `first_purchase_bonus`, `repeat_purchase_bonus`, `daily_bonus`, `weekly_bonus`, `monthly_bonus`, `event_bonus`, `special_bonus`, `level_up_bonus`, `gift_bonus`, `loyalty_bonus`, `profile_completion_bonus`, `activation_bonus`, `rank_bonus`

**فعال در موتور:** pair, balance, sponsor, depth, first-purchase, repeat-purchase, referral (۷ نوع).
**نرخ‌ها:** همه صفر — §۱۳.۱ «تا تصویب، غیرمصوب».

## هویت بصری (§۱۹)
بنفش اصلی `#291443` · بنفش تیره `#190d2c` · طلایی `#d5b064` · Header 76px · Container 1240px · fa/en/ar · RTL+LTR · ریال (تومان ۱:۱۰).
