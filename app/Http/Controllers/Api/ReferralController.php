<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Referral;
use App\Models\Reward;
use App\Services\ReferralService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class ReferralController extends Controller
{
    /**
     * Return the authenticated user's referral dashboard
     * (link, stats, referred users and recent rewards).
     */
    public function index(Request $request, ReferralService $referrals): JsonResponse
    {
        $user = $request->user();

        // Single query to get all referred IDs (fixes N+1).
        $referredUserIds = Referral::where('referrer_id', $user->id)->pluck('referred_id');

        // Single query to find which referred users have purchased (fixes N+1).
        $purchasedIds = Order::whereIn('user_id', $referredUserIds)
            ->where('payment_status', 'paid')
            ->distinct()
            ->pluck('user_id');

        // Eager-load the referred users in a single query (fixes N+1).
        $referred = Referral::where('referrer_id', $user->id)
            ->with('referred:id,name,created_at')
            ->latest('created_at')
            ->get()
            ->map(fn ($r) => [
                'name' => $r->referred?->name ?? 'Unknown',
                'created_at' => $r->created_at,
                'has_purchased' => $purchasedIds->contains($r->referred_id),
            ]);

        // Cache the stats for 5 minutes to reduce DB load.
        $stats = Cache::remember("referral.stats.{$user->id}", 300, function () use ($user) {
            return [
                'total_referred' => Referral::where('referrer_id', $user->id)->count(),
                'completed' => Referral::where('referrer_id', $user->id)->where('status', 'completed')->count(),
                'rewards_count' => Reward::where('user_id', $user->id)->count(),
                'rewards_total' => (float) Reward::where('user_id', $user->id)->sum('amount'),
            ];
        });

        return response()->json(['data' => [
            'code' => $referrals->generateCode($user),
            'link' => $referrals->link($user),
            'stats' => $stats,
            'referred' => $referred,
            'rewards' => Reward::where('user_id', $user->id)->latest('created_at')->limit(20)->get(),
        ]]);
    }
}
