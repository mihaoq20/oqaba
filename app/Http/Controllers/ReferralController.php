<?php

namespace App\Http\Controllers;

use App\Models\Referral;
use App\Models\Order;
use App\Services\ReferralService;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;

class ReferralController extends Controller
{
    /**
     * Display the referral dashboard.
     */
    public function index(ReferralService $referrals): View
    {
        $user = auth()->user();

        // Build the referred-users list the view expects (name, created_at, has_purchased).
        $purchasedIds = Order::whereIn('user_id', Referral::where('referrer_id', $user->id)->pluck('referred_id'))
            ->where('payment_status', 'paid')
            ->distinct()
            ->pluck('user_id');

        $items = Referral::where('referrer_id', $user->id)
            ->with('referred')
            ->latest('created_at')
            ->get()
            ->map(fn ($r) => (object) [
                'name' => $r->referred?->name ?? 'Unknown',
                'created_at' => $r->created_at,
                'has_purchased' => $purchasedIds->contains($r->referred_id),
            ])
            ->values();

        $referralList = new LengthAwarePaginator(
            $items->values(),
            $items->count(),
            15,
            (int) request()->query('page', 1)
        );

        return view('referral.index', [
            'referralLink' => $referrals->link($user),
            'referrals' => $referralList,
        ]);
    }
}