<?php

namespace Tests\Feature;

use App\Exceptions\InsufficientFundsException;
use App\Exceptions\WalletException;
use App\Models\Order;
use App\Models\Setting;
use App\Models\User;
use App\Models\VendorEarning;
use App\Models\WithdrawalRequest;
use App\Services\VendorCommissionService;
use App\Services\VendorWalletService;
use App\Support\MoneyMath;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\EcommerceSeeder;
use Tests\TestCase;

/**
 * §17 Wallet & Ledger safety — end-to-end invariants:
 *
 *  - exact-decimal (BCMath) balance checks, never float arithmetic
 *  - minimum-amount guard
 *  - idempotent withdrawal requests (double-submit / replay → one row)
 *  - TOCTOU-safe check-then-act under row locks
 *  - FIFO partial settlement via vendor_earnings.settled_amount (settle EXACTLY)
 *  - single-transition state machine (pending → paid | rejected, once)
 *  - rule_version / currency audit columns on both sub-ledgers
 */
class WalletLedgerTest extends TestCase
{
    use EcommerceSeeder;
    use RefreshDatabase;

    protected VendorWalletService $wallet;

    protected function setUp(): void
    {
        parent::setUp();

        $this->wallet = app(VendorWalletService::class);
        Setting::set('vendor_min_withdrawal', '0');
    }

    /**
     * Create one pending vendor earning row (real order + product FK chain).
     */
    private function earningFor(User $vendor, string $vendorShare, ?string $sale = null): VendorEarning
    {
        $sale = $sale ?? $vendorShare;

        $product = $this->makeProduct($vendor, null, [
            'price' => (float) $sale,
            'discount_price' => (float) $sale,
        ]);

        $buyer = $this->makeCustomer();
        $order = Order::create([
            'order_number' => 'WLT'.Str::upper(Str::random(10)),
            'user_id' => $buyer->id,
            'total_amount' => $sale,
            'discount_amount' => '0',
            'final_amount' => $sale,
            'refunded_amount' => '0',
            'status' => 'delivered',
            'payment_method' => 'card',
            'payment_status' => 'paid',
        ]);
        $order->items()->create([
            'product_id' => $product->id,
            'quantity' => 1,
            'price' => $sale,
            'total_price' => $sale,
        ]);

        return VendorEarning::create([
            'user_id' => $vendor->id,
            'order_id' => $order->id,
            'product_id' => $product->id,
            'sale_amount' => $sale,
            'commission' => '0',
            'vendor_share' => $vendorShare,
            'status' => 'pending',
            'settled_amount' => '0',
            'rule_version' => '1.0.0',
            'currency' => 'IRR',
        ]);
    }

    private function key(string $suffix = ''): string
    {
        return 'key-'.Str::lower(Str::random(10)).$suffix;
    }

    private function isSameDecimal(string $actual, string $expected): void
    {
        $this->assertSame(0, MoneyMath::compare($actual, $expected), "expected {$expected}, got {$actual}");
    }

    // ─── Balance & guards ──────────────────────────────────────────────────────

    public function test_available_balance_subtracts_reserved_pending_requests(): void
    {
        $vendor = $this->makeSeller();
        $this->earningFor($vendor, '100.00');

        $this->isSameDecimal($this->wallet->available($vendor), '100.00');

        $this->wallet->requestWithdrawal($vendor, '40.00', 'bank', 'acct-1', $this->key());
        $this->isSameDecimal($this->wallet->available($vendor), '60.00');

        $this->wallet->requestWithdrawal($vendor, '30.00', 'bank', 'acct-1', $this->key());
        $this->isSameDecimal($this->wallet->available($vendor), '30.00');
    }

    public function test_minimum_withdrawal_amount_is_enforced(): void
    {
        $vendor = $this->makeSeller();
        $this->earningFor($vendor, '100.00');
        Setting::set('vendor_min_withdrawal', '10.00');

        $this->expectException(InsufficientFundsException::class);
        $this->wallet->requestWithdrawal($vendor, '5.00', 'bank', 'acct-1', $this->key());

        $this->assertSame(0, WithdrawalRequest::count());
    }

    public function test_withdrawal_cannot_exceed_available_balance(): void
    {
        $vendor = $this->makeSeller();
        $this->earningFor($vendor, '100.00');

        $this->wallet->requestWithdrawal($vendor, '60.00', 'bank', 'acct-1', $this->key());

        $this->expectException(InsufficientFundsException::class);
        $this->wallet->requestWithdrawal($vendor, '60.00', 'bank', 'acct-2', $this->key());
    }

    public function test_zero_amount_withdrawal_is_rejected(): void
    {
        $vendor = $this->makeSeller();
        $this->earningFor($vendor, '100.00');

        $this->expectException(WalletException::class);
        $this->wallet->requestWithdrawal($vendor, '0.00', 'bank', 'acct-1', $this->key());

        $this->assertSame(0, WithdrawalRequest::count());
    }

    // ─── Idempotency (§17 rule 13) ─────────────────────────────────────────────

    public function test_replayed_idempotency_key_returns_original_row(): void
    {
        $vendor = $this->makeSeller();
        $this->earningFor($vendor, '100.00');

        $key = $this->key();
        $first = $this->wallet->requestWithdrawal($vendor, '40.00', 'bank', 'acct-1', $key);
        $replay = $this->wallet->requestWithdrawal($vendor, '40.00', 'bank', 'acct-1', $key);

        $this->assertSame($first->id, $replay->id);
        $this->assertSame(1, WithdrawalRequest::where('idempotency_key', $key)->count());
        $this->isSameDecimal($this->wallet->available($vendor), '60.00'); // reserved exactly once
    }

    public function test_replayed_intent_is_deduplicated_across_sessions(): void
    {
        $vendor = $this->makeSeller();
        $this->earningFor($vendor, '100.00');

        // Two submissions of the *same intent* without any explicit key — as
        // if they came from two different sessions/browsers — must collapse
        // into a single row via the deterministic derived key.
        $first = $this->wallet->requestWithdrawal($vendor, '40.00', 'bank', 'acct-1');
        $replay = $this->wallet->requestWithdrawal($vendor, '40.00', 'bank', 'acct-1');

        $this->assertSame($first->id, $replay->id);
        $this->assertSame(1, WithdrawalRequest::count());
        $this->isSameDecimal($this->wallet->available($vendor), '60.00'); // reserved exactly once
    }

    public function test_distinct_withdrawals_are_not_collapsed_by_derived_key(): void
    {
        $vendor = $this->makeSeller();
        $this->earningFor($vendor, '100.00');

        $a = $this->wallet->requestWithdrawal($vendor, '30.00', 'bank', 'acct-1');
        $b = $this->wallet->requestWithdrawal($vendor, '30.00', 'bank', 'acct-2');

        $this->assertNotSame($a->id, $b->id);
        $this->assertSame(2, WithdrawalRequest::count());
    }

    public function test_derived_idempotency_key_is_deterministic_and_distinct(): void
    {
        $vendor = $this->makeSeller();

        $k1 = $this->wallet->deriveIdempotencyKey($vendor, '40.00', 'bank', 'acct-1');
        $k2 = $this->wallet->deriveIdempotencyKey($vendor, '40.00', 'bank', 'acct-1');
        $k3 = $this->wallet->deriveIdempotencyKey($vendor, '40.00', 'bank', 'acct-2');

        $this->assertSame($k1, $k2);
        $this->assertNotSame($k1, $k3);
        $this->assertSame(40, strlen($k1)); // fits the 64-char column comfortably
    }

    public function test_duplicate_idempotency_key_is_rejected_at_database_level(): void
    {
        $vendor = $this->makeSeller();
        $this->earningFor($vendor, '100.00');

        $key = $this->key();
        $this->wallet->requestWithdrawal($vendor, '40.00', 'bank', 'acct-1', $key);

        // Bypass the service replay guard entirely — the unique index must fire.
        $this->expectException(QueryException::class);
        WithdrawalRequest::create([
            'user_id' => $vendor->id,
            'amount' => '10.00',
            'payment_method' => 'bank',
            'account_info' => 'other',
            'status' => 'pending',
            'idempotency_key' => $key,
            'rule_version' => '1.0.0',
            'currency' => 'IRR',
        ]);
    }

    // ─── TOCTOU / race safety (§23 scenario 17) ────────────────────────────────

    public function test_two_racing_requests_cannot_exceed_available_balance(): void
    {
        $vendor = $this->makeSeller();
        $this->earningFor($vendor, '100.00');

        // Each request alone "looks fine" against 100, but together they
        // exceed it. Only the first may win — the reservation of the first
        // must be visible inside the second's locked transaction.
        $this->wallet->requestWithdrawal($vendor, '60.00', 'bank', 'acct-1', $this->key());

        try {
            $this->wallet->requestWithdrawal($vendor, '60.00', 'bank', 'acct-2', $this->key());
            $this->fail('second racing request should have been rejected');
        } catch (InsufficientFundsException $e) {
            // expected
        }

        $reserved = (string) WithdrawalRequest::where('status', 'pending')->sum('amount');
        $this->isSameDecimal($reserved, '60.00');
        $this->isSameDecimal($this->wallet->available($vendor), '40.00');
    }

    // ─── Settle EXACTLY (partial settlement) ───────────────────────────────────

    public function test_approval_settles_only_the_requested_amount(): void
    {
        $vendor = $this->makeSeller();
        $rowA = $this->earningFor($vendor, '50.00');
        $rowB = $this->earningFor($vendor, '50.00');

        $request = $this->wallet->requestWithdrawal($vendor, '75.00', 'bank', 'acct-1', $this->key());
        $this->wallet->approve($request);

        $a = $rowA->fresh();
        $b = $rowB->fresh();

        // FIFO: first row fully settled, second row PARTIALLY settled.
        $this->assertSame('settled', $a->status);
        $this->isSameDecimal((string) $a->settled_amount, '50.00');
        $this->assertNotNull($a->settled_at);

        $this->assertSame('pending', $b->status);
        $this->isSameDecimal((string) $b->settled_amount, '25.00');
        $this->assertNull($b->settled_at);

        $this->assertSame('paid', $request->fresh()->status);
    }

    public function test_pending_earnings_decrease_exactly_by_approved_amount(): void
    {
        $vendor = $this->makeSeller();
        $this->earningFor($vendor, '50.00');
        $this->earningFor($vendor, '50.00');

        $commission = app(VendorCommissionService::class);
        $this->isSameDecimal($commission->pendingEarnings($vendor), '100.00');

        $request = $this->wallet->requestWithdrawal($vendor, '75.00', 'bank', 'acct-1', $this->key());
        $this->wallet->approve($request);

        // 100 − 75 = 25 still pending (row B contributes 50 − 25).
        $this->isSameDecimal($commission->pendingEarnings($vendor), '25.00');
        $this->isSameDecimal($this->wallet->available($vendor), '25.00');
    }

    public function test_second_approval_of_same_row_settles_remaining_balance(): void
    {
        $vendor = $this->makeSeller();
        $rowA = $this->earningFor($vendor, '50.00');
        $rowB = $this->earningFor($vendor, '50.00');

        $first = $this->wallet->requestWithdrawal($vendor, '75.00', 'bank', 'acct-1', $this->key());
        $this->wallet->approve($first);

        // The remaining 25 on row B is now the only available balance.
        $this->isSameDecimal($this->wallet->available($vendor), '25.00');

        $second = $this->wallet->requestWithdrawal($vendor, '25.00', 'bank', 'acct-2', $this->key());
        $this->wallet->approve($second);

        // Nothing left, and row B must now be fully settled (50 = 25 + 25).
        $this->isSameDecimal(app(VendorCommissionService::class)->pendingEarnings($vendor), '0.00');
        $this->assertSame('settled', $rowB->fresh()->status);
        $this->isSameDecimal((string) $rowB->fresh()->settled_amount, '50.00');
    }

    public function test_settle_exact_rolls_back_when_pool_is_insufficient(): void
    {
        $vendor = $this->makeSeller();
        $row = $this->earningFor($vendor, '30.00');

        $this->expectException(WalletException::class);
        $this->wallet->settleExact($vendor, '75.00');

        // The failed settlement must not leave a half-settled row behind.
        $fresh = $row->fresh();
        $this->assertSame('pending', $fresh->status);
        $this->isSameDecimal((string) $fresh->settled_amount, '0.00');
        $this->assertNull($fresh->settled_at);
    }

    // ─── State machine (act once) ──────────────────────────────────────────────

    public function test_approving_the_same_request_twice_fails(): void
    {
        $vendor = $this->makeSeller();
        $this->earningFor($vendor, '100.00');

        $request = $this->wallet->requestWithdrawal($vendor, '40.00', 'bank', 'acct-1', $this->key());
        $this->wallet->approve($request);

        try {
            $this->wallet->approve($request);
            $this->fail('double-approve should have thrown');
        } catch (WalletException $e) {
            // expected
        }

        $this->assertSame('paid', $request->fresh()->status);
    }

    public function test_rejecting_the_same_request_twice_fails(): void
    {
        $vendor = $this->makeSeller();
        $this->earningFor($vendor, '100.00');

        $request = $this->wallet->requestWithdrawal($vendor, '40.00', 'bank', 'acct-1', $this->key());
        $this->wallet->reject($request);

        try {
            $this->wallet->reject($request);
            $this->fail('double-reject should have thrown');
        } catch (WalletException $e) {
            // expected
        }

        $this->assertSame('rejected', $request->fresh()->status);
    }

    public function test_reject_releases_the_reserved_amount(): void
    {
        $vendor = $this->makeSeller();
        $this->earningFor($vendor, '100.00');

        $request = $this->wallet->requestWithdrawal($vendor, '60.00', 'bank', 'acct-1', $this->key());
        $this->isSameDecimal($this->wallet->available($vendor), '40.00');

        $this->wallet->reject($request, 'wrong account');

        $this->assertSame('rejected', $request->fresh()->status);
        $this->isSameDecimal($this->wallet->available($vendor), '100.00');
        // Earnings untouched: nothing was settled by a rejection.
        $this->assertSame(0, VendorEarning::where('status', '!=', 'pending')->count());
    }

    // ─── Audit columns (§17) ───────────────────────────────────────────────────

    public function test_withdrawal_requests_carry_rule_version_and_currency(): void
    {
        $vendor = $this->makeSeller();
        $this->earningFor($vendor, '100.00');

        Setting::set('financial_rule_version', '1.2.0');

        $key = $this->key();
        $request = $this->wallet->requestWithdrawal($vendor, '40.00', 'bank', 'acct-1', $key);
        $fresh = $request->fresh();

        $this->assertSame('1.2.0', $fresh->rule_version);
        $this->assertSame('IRR', $fresh->currency);
        $this->assertSame($key, $fresh->idempotency_key);
        $this->assertNull($fresh->processed_at);
        $this->assertNull($fresh->admin_note);
    }

    public function test_commission_engine_stamps_earnings_audit_columns(): void
    {
        $vendor = $this->makeSeller();
        $product = $this->makeProduct($vendor, null, [
            'price' => 100.00,
            'discount_price' => 100.00,
        ]);

        $buyer = $this->makeCustomer();
        $order = Order::create([
            'order_number' => 'CMP'.Str::upper(Str::random(10)),
            'user_id' => $buyer->id,
            'total_amount' => '100.00',
            'discount_amount' => '0',
            'final_amount' => '100.00',
            'refunded_amount' => '0',
            'status' => 'delivered',
            'payment_method' => 'card',
            'payment_status' => 'paid',
        ]);
        $order->items()->create([
            'product_id' => $product->id,
            'quantity' => 1,
            'price' => '100.00',
            'total_price' => '100.00',
        ]);

        Setting::set('financial_rule_version', '2.0.0');

        $commission = app(VendorCommissionService::class);
        $this->assertSame(1, $commission->processOrder($order));

        $earning = VendorEarning::first();
        $this->assertSame('pending', $earning->status);
        $this->isSameDecimal((string) $earning->settled_amount, '0.00');
        $this->assertSame('2.0.0', $earning->rule_version);
        $this->assertSame('IRR', $earning->currency);

        // Idempotent re-dispatch: no duplicate row.
        $this->assertSame(0, $commission->processOrder($order));
        $this->assertSame(1, VendorEarning::count());
    }

    // ─── HTTP endpoints ────────────────────────────────────────────────────────

    public function test_seller_can_withdraw_over_http_and_replays_are_noops(): void
    {
        $seller = $this->makeSeller();
        $this->earningFor($seller, '100.00');

        $payload = [
            'amount' => '40.00',
            'payment_method' => 'bank',
            'account_info' => '021-1234567',
        ];

        $this->actingAs($seller)
            ->post('/seller/commission/withdraw', $payload)
            ->assertRedirect();

        $this->assertDatabaseHas('withdrawal_requests', [
            'user_id' => $seller->id,
            'amount' => '40.00',
            'status' => 'pending',
        ]);

        // Double-click / lost-response replay: same intent → derived key
        // matches → no second row, even though this is a fresh HTTP request.
        $this->actingAs($seller)
            ->post('/seller/commission/withdraw', $payload)
            ->assertRedirect();

        $this->assertSame(1, WithdrawalRequest::where('user_id', $seller->id)->count());
    }

    public function test_admin_can_approve_withdrawal_over_http(): void
    {
        $vendor = $this->makeSeller();
        $admin = $this->makeAdmin();
        $this->earningFor($vendor, '100.00');

        $request = $this->wallet->requestWithdrawal($vendor, '75.00', 'bank', 'acct-1', $this->key());

        $this->actingAs($admin)
            ->patch("/admin/vendors/withdrawals/{$request->id}/approve", ['admin_note' => 'paid via wire'])
            ->assertRedirect();

        $fresh = $request->fresh();
        $this->assertSame('paid', $fresh->status);
        $this->assertSame('paid via wire', $fresh->admin_note);
        $this->assertNotNull($fresh->processed_at);

        // A second approval attempt must fail cleanly and change nothing.
        $this->actingAs($admin)
            ->patch("/admin/vendors/withdrawals/{$request->id}/approve")
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame('paid', $request->fresh()->status);
    }

    public function test_admin_can_reject_withdrawal_over_http(): void
    {
        $vendor = $this->makeSeller();
        $admin = $this->makeAdmin();
        $this->earningFor($vendor, '100.00');

        $request = $this->wallet->requestWithdrawal($vendor, '60.00', 'bank', 'acct-1', $this->key());

        $this->actingAs($admin)
            ->patch("/admin/vendors/withdrawals/{$request->id}/reject", ['admin_note' => 'suspicious'])
            ->assertRedirect();

        $fresh = $request->fresh();
        $this->assertSame('rejected', $fresh->status);
        $this->assertSame('suspicious', $fresh->admin_note);
        $this->assertNotNull($fresh->processed_at);

        // Rejection released the reservation: full balance is withdrawable again.
        $this->isSameDecimal($this->wallet->available($vendor), '100.00');
    }
}