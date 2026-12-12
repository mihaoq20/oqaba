<?php

namespace App\Http\Controllers\Seller;

use App\Exceptions\WalletException;
use App\Http\Controllers\Controller;
use App\Models\VendorEarning;
use App\Models\WithdrawalRequest;
use App\Services\VendorCommissionService;
use App\Services\VendorWalletService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CommissionController extends Controller
{
    /**
     * Show the vendor's commission / earnings dashboard.
     */
    public function index(): View
    {
        $user = auth()->user();
        $commission = app(VendorCommissionService::class);
        $wallet = app(VendorWalletService::class);

        $earnings = VendorEarning::with(['order', 'product'])
            ->where('user_id', $user->id)
            ->latest()
            ->paginate(15);

        $withdrawals = WithdrawalRequest::where('user_id', $user->id)
            ->latest()
            ->take(10)
            ->get();

        // Exact decimal strings (float ممنوب, §14 rule 14); cast to float only for display.
        $pending = $commission->pendingEarnings($user);
        $reserved = (string) WithdrawalRequest::where('user_id', $user->id)
            ->where('status', 'pending')
            ->sum('amount');

        $stats = [
            'pending' => (float) $pending,
            'reserved' => (float) $reserved,
            'available' => (float) $wallet->available($user),
            'total' => (float) $commission->totalEarnings($user),
            'commission_percent' => (float) $commission->commissionPercent(),
            'min_withdrawal' => (float) $wallet->minimum(),
        ];

        return view('seller.commission.index', compact('earnings', 'withdrawals', 'stats'));
    }

    /**
     * Create a withdrawal request (idempotent, race-safe — see VendorWalletService).
     */
    public function storeWithdrawal(Request $request): RedirectResponse
    {
        $user = auth()->user();
        $wallet = app(VendorWalletService::class);

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:1'],
            'payment_method' => ['required', 'string', 'max:50', 'in:bank,wallet'],
            'account_info' => ['required', 'string', 'max:255'],
        ]);

        // Idempotency (§17 rule 13): the service derives a deterministic key
        // from the withdrawal intent, so a double-click, retry or cross-session
        // replay of the same submission returns the original row — no dup.
        try {
            $wallet->requestWithdrawal(
                $user,
                (string) $data['amount'],
                $data['payment_method'],
                $data['account_info']
            );
        } catch (WalletException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('seller.commission.index')->with('success', 'Withdrawal request submitted.');
    }
}
