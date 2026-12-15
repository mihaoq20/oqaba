# Open-Issue implementation notes (OI-2 · OI-3 · OI-7 · OI-10)

These notes are the design record for the four issues implemented together. Each
follows the project's "design note first" rule and cites the acceptance criteria it
satisfies. Invariants relied on: **D12** (`users.balance` is a cache; `payout_ledger`
is the source of truth and is append-only) and **OI-15** (the reward engine is the
single writer of `Reward` / `PayoutLedger` on the `Order` → paid transition).

---

## OI-2 — Anti-fraud checks on the reward path

**Goal.** Detect the classic self-cash-out patterns (user buying their own stock /
their upline's stock, or laundering reward volume through a self-owned upline) and
suppress + flag the reward payout.

**Detection model (why these rules).** A user is *fraud-dependent* on another when
they control the same real-world identity (shared `phone` or `email`) or share a
referral link. The engine's upline is exactly the set of users who would be *paid*
for this order (binary-tree ancestors + the `Referral.referrer`), so the check is:
*if any user in my upline is fraud-dependent on me, the payout is suspicious.*
That single predicate covers:
- **Self-purchase** (buyer is their own ancestor — `binary_tree` self-parent, or
  their own `referred_by`), and
- **Upline purchase** (a sponsor / upline who shares my phone/email, or who I
  directly referred, is in the upline I would pay).

**Data-model diff.** `orders` gains two columns:
- `suspicious : boolean default false`
- `fraud_reasons : json nullable` — human-readable reasons (en).

**Service.** `App\Services\FraudCheckService`:
- `evaluate(User $buyer): array{reasons: string[], upline: int[]}`
- `uplineUserIds(User $buyer): int[]` — binary-tree ancestors (bounded walk) ∪ `Referral.referrer`.
- `isSelfPurchase(int $buyerId, array $upline): bool` — buyer ∈ upline (self-parent / self-referral).
- `uplineSharingIdentity(User $buyer, array $upline): int[]` — upline members sharing `phone`/`email` with the buyer (null-safe).

**Integration.** `RewardEngineService::processOrder()` runs the check *before* any
`place()` / `credit()`. If reasons are found it flags the order (`suspicious=true`,
`fraud_reasons`) and returns — **no** `Reward`, **no** `PayoutLedger`, **no**
`binary_tree` movement (the payout is fully suppressed). `Order` casts the two
new columns.

**Migration.** `add_fraud_flags_to_orders_table`.

**Acceptance criteria.**
- ✅ user buying their own stock → payout blocked + order flagged (self-purchase).
- ✅ user buying upline's stock (shared phone/email, or self-owned upline) → blocked + flagged.
- ✅ `order` gets `suspicious` + `fraud_reasons` (data-model diff).
- ✅ no `Reward` / `payout_ledger` written when flagged.
- ✅ legitimate sponsor/buyer (distinct identities) still earn (existing `RewardEngineSafetyTest` stays green).

---

## OI-3 — Versioned reward rates with effective dates

**Goal.** Replace the flat `settings` key/value rates with auditable, effective-date
versions; stamp every credit with the version that produced it.

**Data-model diff.** New `rate_versions` table:
- `version : string` — e.g. `1.2.0`.
- `effective_from : datetime`.
- `rates : json` — `key => value` (same keys the engine already reads).
- `is_active : boolean default false` — exactly one active version (managed transactionally).

**Service.** `App\Services\RateResolverService` (stateless, safe as a shared instance):
- `activeVersion(): ?RateVersion` — `is_active` row, most-recent `effective_from` first.
- `rate(key, default): string` — **precedence:** active version → legacy `Setting::get` → default. This preserves the existing `Setting`-driven flow when no version is active (keeps `RewardEngineSafetyTest` green) and lets an admin published version win.
- `activeVersionString(): string` — version string for the ledger `rule_version` stamp (falls back to `financial_rule_version`).
- `create / update / activate` — admin mutations; activating one version deactivates the others atomically.

**Integration.**
- `RewardEngineService::rate()` delegates to the resolver (single source of truth).
- `ProcessReward` stamps `rule_version` from `activeVersionString()`.
- Admin CRUD in `SettingController` (`GET /admin/settings/rates`, `POST …/rates`,
  `PATCH …/rates/{rate}`) behind the existing `auth + role:admin` web group.

**Migration.** `create_rate_versions_table`.

**Acceptance criteria.**
- ✅ versioned rates with effective dates stored (`rate_versions`).
- ✅ every credit carries the rate version (ledger `rule_version` = active version).
- ✅ admin can create / update / activate (SettingController + routes + service).
- ✅ legacy flat `Setting` rates still resolve when no version is active.

---

## OI-7 — User-to-user balance transfer

**Goal.** Move available balance between two users, ledger-backed, idempotent,
with a negative-balance guard.

**Service.** `App\Services\TransferService::transfer(User $from, User $to, string $amount, string $idempotencyKey): PayoutLedger`
Runs in `DB::transaction()` on `payout_ledger` (source of truth):
1. `lockForUpdate()` the two `users` rows (serializes concurrent debits — one wins).
2. `from.id === to.id` → reject (no self-transfer).
3. Available = `from.balance` (already excludes `pending_withdrawals`). `amount > available` → `InsufficientFundsException`.
4. `MoneyMath::validateAmount` (2-dp, non-negative, bounded).
5. Insert **debit** (`amount = -X`, `user=from`, `source=transfer`) and **credit**
   (`amount = +X`, `user=to`, `source=transfer`) — both stamped with the same
   idempotency-derived key and `rule_version`. The composite unique (idempotency_key, reward_type)
   index makes a replay a no-op (no second pair).
6. `from.balance -= X`, `to.balance += X`.

This preserves **D12**: each user's `balance` delta equals their `payout_ledger`
delta, so `reconcile:ledger` stays consistent.

**HTTP.** `POST /api/v1/transfer` (`auth:sanctum`, `throttle:transfer`),
`TransferRequest` validation (recipient, amount, optional idempotency key).
`InsufficientFundsException` → `400 {error: insufficient_funds}`; validation → `422`.

**Acceptance criteria.**
- ✅ balance moves from sender to receiver.
- ✅ **payout_ledger** gets a **negative (debit)** and a **positive (credit)** entry (D12).
- ✅ negative-balance guard (`InsufficientFundsException`).
- ✅ idempotent (replay → no second pair).
- ✅ route exists (`POST /api/v1/transfer`).
- ✅ sender balance can't go negative.

---

## OI-10 — Rate limiting for sensitive endpoints

**Goal.** Named, per-user throttle limiters on the sensitive endpoints, defined in
`AppServiceProvider`.

**Limiters** (`RateLimiter::for`):
- `transfer` — 10/min (user-scoped) → `POST /api/v1/transfer`.
- `rewards` — 30/min → `GET /api/v1/rewards`, `GET /api/v1/rewards/summary`.
- `api` — 60/min (defensive, in case the default `api` group references it).

Limiters key on the `auth:sanctum` user id (fallback: ip), stored in the configured
cache store (array in tests → isolated per test).

**Acceptance criteria.**
- ✅ limiters defined in `AppServiceProvider`.
- ✅ applied to the sensitive endpoints.
- ✅ 11th rapid transfer (within limit) → `429 Too Many Requests`.
