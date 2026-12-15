# DATABASE — عُقابا

**موتور توسعه:** SQLite (`:memory:` در تست) · **هدف تولید:** PostgreSQL/MySQL (مهاجرت = BLOCKED, OI-9)

## جدول‌ها (به تفکیک)

### هویت و نقش
- **users** — هویت واحد. ستون‌های مالی: `referral_code`, `referred_by` (FK users)، `balance` decimal(15,2)، `role_id` (nullable).
- **roles** + **user_role** (pivot) — چندنقشی. `users.role_id` = نقش اصلی.
- **settings** — `key`(unique) / `value`(text). منبع همه‌ی نرخ‌ها.

### بازارگاه
- **brands, categories, products, product_images** — کالا.
- **carts, cart_items** — سبد.
- **orders** — `total_amount`, `discount_amount`, `final_amount`, `refunded_amount` (decimal 15,2)، `status`(pending/processing/shipped/delivered/cancelled)، `payment_status`(unpaid/paid/refunded).
- **order_items** — آیتم‌های سفارش.

### شبکه و پاداش
- **binary_tree** — `user_id`(unique)، `parent_id`(FK خود)، `position`(root/left/right)، `level`، `personal/left/right_volume` (decimal 14,2).
- **payout_ledger** — **منبع حقیقت اعتبار.** `amount` decimal(**14**,2)، `reward_type`، `status`(pending/completed/failed)، `idempotency_key`(unique)، `source`، `rule_version`، `currency`(IRR)، `reversal_of`(FK خود).
- **rewards** — تاریخچه‌ی append-only. `amount` decimal(15,2)، `type`، `status`(pending/credited/used)؛ UNIQUE(user_id, order_id, type).
- **referrals** — `referrer_id`, `referred_id`, `status`(pending/accepted)، `completed_at`، index(referrer,referred).

### فروشنده
- **vendor_profiles, vendor_earnings** (`sale_amount`,`commission`,`vendor_share`,`settled_amount`,`status` pending/settled/withdrawn) ، **withdrawal_requests** (`idempotency_key` unique).

## قواعد مالی در سطح DB
1. **Idempotency** — UNIQUE `payout_ledger.idempotency_key` + UNIQUE `rewards(user_id,order_id,type)`.
2. **Append-only** — هیچ سطر مالی DELETE/UPDATE نمی‌شود؛ معکوس = سطر جدید با `reversal_of`.
3. **پیش‌فرض صفر** — `balance` و `refunded_amount` صفر؛ نرخ‌ها از `settings` (غیرمصوب).
4. **بافتاری** — `payout_ledger` و `rewards` هر دو append-only؛ `users.balance` cache است.

## ناهماهنگی‌های یافت‌شده (کودک، گزارش می‌شود)

| # | موضوع | اثر |
|---|---|---|
| DB-1 | `payout_ledger.amount` = decimal(**14**,2) ولی `rewards/vendor_earnings` = decimal(**15**,2) | ناهماهنگی ابعاد؛ برای مبالغ IRR عملاً overflow نمی‌کند ولی باید یکسان شود |
| DB-2 | کامنت `rewards.type` = «order, referral, bonus» ولی موتور نوع‌هایی مثل `pair_bonus` می‌نویسد | فقط کامنت فرسوده — ستون string است، اثر عملکردی ندارد |
| DB-3 | کامنت `rewards.status` = «pending, credited, used» ولی `ProcessReward` مقدار `completed` می‌نویسد | فقط کامنت فرسوده — ستون string است |

> این سه مورد **باگ عملکردی نیستند** (ستون‌ها string/decimal آزادند) اما برای تمیزی schema باید کامنت/ابعاد یکسان شوند. در OI ثبت شد.
