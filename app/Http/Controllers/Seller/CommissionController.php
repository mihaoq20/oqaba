<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Models\VendorEarning;
use App\Models\WithdrawalRequest;
use App\Services\VendorCommissionService;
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
        $service = app(VendorCommissionService::class);

        $earnings = VendorEarning::with(['order', 'product'])
            ->where('user_id', $user->id)
            ->latest()
            ->paginate(15);

        $withdrawals = WithdrawalRequest::where('user_id', $user->id)
            ->latest()
            ->take(10)
            ->get();

        $pending = $service->pendingEarnings($user);
        $reserved = (float) WithdrawalRequest::where('user_id', $user->id)
            ->where('status', 'pending')
            ->sum('amount');

        $stats = [
            'pending' => $pending,
            'reserved' => $reserved,
            'available' => max(0, round($pending - $reserved, 2)),
            'total' => $service->totalEarnings($user),
            'commission_percent' => $service->commissionPercent(),
            'min_withdrawal' => (float) Setting::get('vendor_min_withdrawal', 0),
        ];

        return view('seller.commission.index', compact('earnings', 'withdrawals', 'stats'));
    }

    /**
     * Create a withdrawal request.
     */
    public function storeWithdrawal(Request $request): RedirectResponse
    {
        $user = auth()->user();
        $service = app(VendorCommissionService::class);

        $minWithdrawal = (float) Setting::get('vendor_min_withdrawal', 0);

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:1'],
            'payment_method' => ['required', 'string', 'max:50', 'in:bank,wallet'],
            'account_info' => ['required', 'string', 'max:255'],
        ]);

        $amount = (float) $data['amount'];

        if ($minWithdrawal > 0 && $amount < $minWithdrawal) {
            return back()->with('error', "Minimum withdrawal amount is {$minWithdrawal}.");
        }

        // Available = pending earnings minus amounts already reserved by pending requests.
        $pending = $service->pendingEarnings($user);
        $reserved = (float) WithdrawalRequest::where('user_id', $user->id)
            ->where('status', 'pending')
            ->sum('amount');
        $available = round($pending - $reserved, 2);

        if ($available <= 0) {
            return back()->with('error', 'You have no available balance to withdraw.');
        }

        if ($amount > $available) {
            return back()->with('error', 'Requested amount exceeds your available balance.');
        }

        WithdrawalRequest::create([
            'user_id' => $user->id,
            'amount' => $amount,
            'payment_method' => $data['payment_method'],
            'account_info' => $data['account_info'],
            'status' => 'pending',
        ]);

        return redirect()->route('seller.commission.index')->with('success', 'Withdrawal request submitted.');
    }
}
