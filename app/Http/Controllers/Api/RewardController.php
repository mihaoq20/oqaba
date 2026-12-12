<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Reward;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class RewardController extends Controller
{
    /**
     * List the authenticated user's rewards with pagination.
     */
    public function index(Request $request): LengthAwarePaginator
    {
        $query = Reward::where('user_id', $request->user()->id)
            ->latest('created_at');

        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        return $query->paginate((int) min(max($request->input('per_page', 20), 1), 100))
            ->withQueryString();
    }

    /**
     * Return a summary of the authenticated user's rewards.
     */
    public function summary(Request $request): JsonResponse
    {
        $userId = $request->user()->id;

        $total = Reward::where('user_id', $userId)->sum('amount');
        $completed = Reward::where('user_id', $userId)->where('status', 'completed')->sum('amount');
        $pending = Reward::where('user_id', $userId)->where('status', 'pending')->sum('amount');

        $byType = Reward::where('user_id', $userId)
            ->selectRaw('type, SUM(amount) as total, COUNT(*) as count')
            ->groupBy('type')
            ->get()
            ->keyBy('type');

        return response()->json(['data' => [
            'total' => (float) $total,
            'completed' => (float) $completed,
            'pending' => (float) $pending,
            'by_type' => $byType,
        ]]);
    }
}