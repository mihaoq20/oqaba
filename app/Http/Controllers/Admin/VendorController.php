<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\WalletException;
use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\VendorProfile;
use App\Models\WithdrawalRequest;
use App\Services\VendorWalletService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class VendorController extends Controller
{
    /**
     * List all vendor profiles with their owner.
     */
    public function index(Request $request): View
    {
        $query = VendorProfile::with('user');

        if ($request->filled('status')) {
            $query->where('is_approved', $request->status === 'approved');
        }

        if ($request->filled('search')) {
            $term = $request->search;
            $query->where(fn($q) => $q
                ->where('store_name', 'like', "%{$term}%")
                ->orWhereHas('user', fn($u) => $u->where('name', 'like', "%{$term}%")
                    ->orWhere('email', 'like', "%{$term}%"))
            );
        }

        $vendors = $query->latest()->paginate(20)->withQueryString();

        return view('admin.vendors.index', compact('vendors'));
    }

    /**
     * Approve a vendor.
     */
    public function approve(int $id): RedirectResponse
    {
        $vendor = VendorProfile::findOrFail($id);
        $vendor->update([
            'is_approved' => true,
            'approved_at' => now(),
            'rejection_reason' => null,
        ]);

        // Ensure the owner has the seller role.
        $sellerRole = Role::where('name', 'seller')->first();
        if ($sellerRole) {
            $vendor->user?->update(['role_id' => $sellerRole->id]);
        }

        return redirect()->route('admin.vendors.index')->with('success', 'Vendor approved.');
    }

    /**
     * Reject a vendor with a reason.
     */
    public function reject(Request $request, int $id): RedirectResponse
    {
        $request->validate([
            'rejection_reason' => ['required', 'string', 'max:1000'],
        ]);

        $vendor = VendorProfile::findOrFail($id);
        $vendor->update([
            'is_approved' => false,
            'approved_at' => null,
            'rejection_reason' => $request->rejection_reason,
        ]);

        return redirect()->route('admin.vendors.index')->with('success', 'Vendor rejected.');
    }

    /**
     * List all withdrawal requests.
     */
    public function withdrawals(Request $request): View
    {
        $query = WithdrawalRequest::with('user');

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $withdrawals = $query->latest()->paginate(20)->withQueryString();

        return view('admin.vendors.withdrawals', compact('withdrawals'));
    }

    /**
     * Approve a withdrawal request.
     *
     * Delegates to the wallet service: locks the row, settles EXACTLY this
     * request's amount from the vendor's pending earnings (partial settlement
     * via vendor_earnings.settled_amount) and marks it paid — once.
     */
    public function approveWithdrawal(Request $request, int $id): RedirectResponse
    {
        $request->validate([
            'admin_note' => ['nullable', 'string', 'max:1000'],
        ]);

        $withdrawal = WithdrawalRequest::findOrFail($id);

        try {
            app(VendorWalletService::class)->approve($withdrawal, $request->input('admin_note', 'Approved by admin.'));
        } catch (WalletException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('admin.vendors.withdrawals')->with('success', 'Withdrawal approved and marked paid.');
    }

    /**
     * Reject a withdrawal request (releases its reservation).
     */
    public function rejectWithdrawal(Request $request, int $id): RedirectResponse
    {
        $request->validate([
            'admin_note' => ['nullable', 'string', 'max:1000'],
        ]);

        $withdrawal = WithdrawalRequest::findOrFail($id);

        try {
            app(VendorWalletService::class)->reject($withdrawal, $request->input('admin_note', 'Rejected by admin.'));
        } catch (WalletException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('admin.vendors.withdrawals')->with('success', 'Withdrawal rejected.');
    }
}
