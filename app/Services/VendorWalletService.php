<?php

namespace App\Services;

use App\Exceptions\InsufficientFundsException;
use App\Exceptions\WalletException;
use App\Models\Setting;
use App\Models\User;
use App\Models\VendorEarning;
use App\Models\WithdrawalRequest;
use App\Support\MoneyMath;
use Illuminate\Support\Facades\DB;

/**
 * Vendor wallet & sub-ledger operations (master prompt §17 کیف پول و دفترکل).
 *
 * The vendor's money lives in two sub-ledgers:
 *
 *  - `vendor_earnings`     : the credit side (pending / settled per product row)
 *  - `withdrawal_requests` : the debit side (reserved while pending, paid or rejected)
 *
 * Invariants enforced here (all math through {@see MoneyMath}, never float):
 *
 *  1. A withdrawal may never exceed `pending earnings - reserved pending requests`.
 *  2. Every check is re-run inside a locked transaction (no TOCTOU / double-spend).
 *  3. Replaying the same idempotency key is a no-op (single row, §14 rule 13).
 *  4. Approval settles exactly the amount requested (partial settlement via
 *     `vendor_earnings.settled_amount`) — never more, never less.
 *  5. A request transitions pending -> paid | rejected exactly once.
 *
 * Every row stamped with `rule_version` + `currency` for audit (§17).
 */
class VendorWalletService
{
    /**
     * The vendor's current available (withdrawable) balance, exact decimal.
     */
    public function available(User $vendor): string
    {
        $pending = (string) $this->commissionService()->pendingEarnings($vendor);
        $reserved = (string) WithdrawalRequest::where('user_id', $vendor->id)
            ->where('status', 'pending')
            ->sum('amount');

        $available = MoneyMath::sub($pending, $reserved);

        return MoneyMath::compare($available, '0') < 0 ? '0' : $available;
    }

    /**
     * The configured minimum withdrawal (exact decimal, '0' when unset).
     */
    public function minimum(): string
    {
        return MoneyMath::normalize(Setting::get('vendor_min_withdrawal', 0));
    }

    /**
     * Idempotency window: identical intents (same vendor / amount / method /
     * account) submitted within this window collapse into one row.
     */
    public const IDEMPOTENCY_WINDOW_SECONDS = 3600;

    /**
     * Deterministic idempotency key for a withdrawal intent (§17): derived
     * from vendor + amount + method + account + an hourly window, so a
     * double-submit, retry, lost-response replay or a completely different
     * session/browser all map to the SAME key and collapse into one row —
     * while a genuinely later identical withdrawal (next window) still goes
     * through as its own request.
     */
    public function deriveIdempotencyKey(
        User $vendor,
        string $amount,
        string $paymentMethod,
        string $accountInfo
    ): string {
        $window = intdiv(time(), self::IDEMPOTENCY_WINDOW_SECONDS);
        $raw = implode('|', [
            $vendor->id,
            MoneyMath::normalize($amount),
            $paymentMethod,
            $accountInfo,
            $window,
        ]);

        return substr(hash('sha256', $raw), 0, 40);
    }

    /**
     * Submit a withdrawal request.
     *
     * Idempotent: re-submission with the same $idempotencyKey (or the same
     * derived intent when $idempotencyKey is null) returns the original row
     * instead of creating a duplicate (double-submit / replay).
     *
     * @throws WalletException when the request is invalid or cannot be covered
     */
    public function requestWithdrawal(
        User $vendor,
        string $amount,
        string $paymentMethod,
        string $accountInfo,
        ?string $idempotencyKey = null
    ): WithdrawalRequest {
        $amount = MoneyMath::normalize($amount);

        if (MoneyMath::compare($amount, '0') <= 0) {
            throw new WalletException('Withdrawal amount must be a positive number.');
        }

        $idempotencyKey ??= $this->deriveIdempotencyKey($vendor, $amount, $paymentMethod, $accountInfo);

        return DB::transaction(function () use ($vendor, $amount, $paymentMethod, $accountInfo, $idempotencyKey) {
            // 1. Replay guard (also enforced by the unique index at DB level).
            $existing = WithdrawalRequest::where('user_id', $vendor->id)
                ->where('idempotency_key', $idempotencyKey)
                ->first();
            if ($existing) {
                return $existing;
            }

            // 2. Lock the vendor row (race-condition guard, §23 scenario 17).
            $vendor = User::whereKey($vendor->id)->lockForUpdate()->firstOrFail();

            $available = $this->available($vendor);
            $min = $this->minimum();

            if (MoneyMath::compare($amount, $min) < 0) {
                throw InsufficientFundsException::forMinimum($min);
            }

            if (MoneyMath::compare($available, '0') <= 0) {
                throw InsufficientFundsException::forBalance();
            }

            if (MoneyMath::compare($amount, $available) > 0) {
                throw InsufficientFundsException::forBalance();
            }

            // 3. Persist the reservation with full audit context (§17).
            return WithdrawalRequest::create([
                'user_id' => $vendor->id,
                'amount' => $amount,
                'payment_method' => $paymentMethod,
                'account_info' => $accountInfo,
                'status' => 'pending',
                'idempotency_key' => $idempotencyKey,
                'rule_version' => Setting::get('financial_rule_version', '1.0.0'),
                'currency' => Setting::get('currency', 'IRR'),
            ]);
        });
    }

    /**
     * Approve a pending request: settle exactly its amount and mark it paid.
     *
     * @throws WalletException when the request is not (or no longer) pending
     */
    public function approve(WithdrawalRequest $request, ?string $adminNote = null): WithdrawalRequest
    {
        return DB::transaction(function () use ($request, $adminNote) {
            /** @var WithdrawalRequest $request */
            $request = $request->fresh();
            $this->assertPending($request);

            $vendor = User::whereKey($request->user_id)->lockForUpdate()->firstOrFail();
            $amount = MoneyMath::normalize($request->amount);

            $this->settleExact($vendor, $amount);

            $request->update([
                'status' => 'paid',
                'processed_at' => now(),
                'admin_note' => $adminNote ?? 'Approved by admin.',
            ]);

            return $request;
        });
    }

    /**
     * Reject a pending request (releases its reservation).
     *
     * @throws WalletException when the request is not (or no longer) pending
     */
    public function reject(WithdrawalRequest $request, ?string $adminNote = null): WithdrawalRequest
    {
        return DB::transaction(function () use ($request, $adminNote) {
            /** @var WithdrawalRequest $request */
            $request = $request->fresh();
            $this->assertPending($request);

            $request->update([
                'status' => 'rejected',
                'processed_at' => now(),
                'admin_note' => $adminNote ?? 'Rejected by admin.',
            ]);

            return $request;
        });
    }

    /**
     * Settle exactly $amount of the vendor's pending earnings (FIFO by id).
     *
     * Uses the per-row `settled_amount` column so a single row can be settled
     * partially across multiple withdrawals — never over-settles the pool.
     *
     * @return int number of earning rows touched
     *
     * @throws WalletException when pending earnings cannot cover $amount
     */
    public function settleExact(User $vendor, string $amount): int
    {
        $remaining = MoneyMath::normalize($amount);
        $touched = 0;

        $earnings = VendorEarning::where('user_id', $vendor->id)
            ->where('status', 'pending')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        foreach ($earnings as $earning) {
            if (MoneyMath::compare($remaining, '0') <= 0) {
                break;
            }

            $unsettled = MoneyMath::sub(
                (string) $earning->vendor_share,
                (string) $earning->settled_amount
            );

            if (MoneyMath::compare($unsettled, '0') <= 0) {
                continue;
            }

            // Settle no more than the row's unsettled portion, and no more
            // than the amount still owed to this withdrawal.
            $take = MoneyMath::compare($unsettled, $remaining) < 0
                ? $unsettled
                : $remaining;

            $newSettled = MoneyMath::add((string) $earning->settled_amount, $take);
            $fullySettled = MoneyMath::compare($newSettled, (string) $earning->vendor_share) >= 0;

            $earning->forceFill([
                'settled_amount' => $newSettled,
                'status' => $fullySettled ? 'settled' : 'pending',
                'settled_at' => $fullySettled ? now() : $earning->settled_at,
            ])->save();

            $remaining = MoneyMath::sub($remaining, $take);
            $touched++;
        }

        if (MoneyMath::compare($remaining, '0') > 0) {
            // Insufficient pending earnings to cover the approval — roll back.
            throw new WalletException('Pending earnings cannot cover the approved amount; nothing was settled.');
        }

        return $touched;
    }

    /**
     * @throws WalletException
     */
    private function assertPending(WithdrawalRequest $request): void
    {
        if (! $request->isPending()) {
            throw new WalletException(
                "Withdrawal #{$request->id} is already {$request->status}; it can only be acted on once."
            );
        }
    }

    private function commissionService(): VendorCommissionService
    {
        return app(VendorCommissionService::class);
    }
}
