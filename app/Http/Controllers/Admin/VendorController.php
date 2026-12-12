<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\VendorProfile;
use App\Models\WithdrawalRequest;
use App\Services\VendorCommissionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
     * Approve a withdrawal request and mark the related earnings as settled.
     */
    public function approveWithdrawal(int $id): RedirectResponse
    {
        $withdrawal = WithdrawalRequest::findOrFail($id);

        return DB::transaction(function () use ($withdrawal) {
            $withdrawal->update([
                'status' => 'paid',
                'processed_at' => now(),
                'admin_note' => 'Approved by admin.',
            ]);

            // Settle the vendor's pending earnings that cover this amount.
            app(VendorCommissionService::class)->settle($withdrawal->user);

            return redirect()->route('admin.vendors.withdrawals')->with('success', 'Withdrawal approved and marked paid.');
        });
    }

    /**
     * Reject a withdrawal request.
     */
    public function rejectWithdrawal(Request $request, int $id): RedirectResponse
    {
        $request->validate([
            'admin_note' => ['nullable', 'string', 'max:1000'],
        ]);

        $withdrawal = WithdrawalRequest::findOrFail($id);
        $withdrawal->update([
            'status' => 'rejected',
            'processed_at' => now(),
            'admin_note' => $request->input('admin_note', 'Rejected by admin.'),
        ]);

        return redirect()->route('admin.vendors.withdrawals')->with('success', 'Withdrawal rejected.');
    }
}
