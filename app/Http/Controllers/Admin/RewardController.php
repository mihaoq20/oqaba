<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BinaryTree;
use App\Models\PayoutLedger;
use App\Models\Referral;
use App\Models\User;
use App\Services\BinaryTreeService;
use Illuminate\Http\Request;

class RewardController extends Controller
{
    /**
     * Rewards overview: payout ledger with filters, summary stats, top referrers.
     */
    public function index(Request $request)
    {
        $ledger = PayoutLedger::query()
            ->with(['user:id,name,email', 'order:id,order_number'])
            ->latest('created_at')
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('reward_type'), fn ($q) => $q->where('reward_type', $request->string('reward_type')))
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = $request->string('search')->trim()->value();
                $q->where(function ($q) use ($term) {
                    $q->whereHas('user', fn ($u) => $u->where('name', 'like', "%{$term}%")
                        ->orWhere('email', 'like', "%{$term}%"))
                        ->orWhereHas('order', fn ($o) => $o->where('order_number', 'like', "%{$term}%"))
                        ->orWhere('description', 'like', "%{$term}%");
                });
            })
            ->paginate(20)
            ->withQueryString();

        $pendingPayouts = PayoutLedger::where('status', 'pending')
            ->selectRaw('COUNT(*) as count, COALESCE(SUM(amount), 0) as total')
            ->first();

        $completedPayouts = PayoutLedger::where('status', 'completed')
            ->selectRaw('COUNT(*) as count, COALESCE(SUM(amount), 0) as total')
            ->first();

        $pendingReferrals = Referral::where('status', 'pending')->count();

        $topReferrers = User::query()
            ->withCount('referralsMade')
            ->having('referrals_made_count', '>', 0)
            ->orderByDesc('referrals_made_count')
            ->limit(5)
            ->get()
            ->map(function (User $u) {
                $u->total_referral_rewards = (float) $u->referralsMade()->sum('reward_amount');
                return $u;
            });

        $rewardTypes = PayoutLedger::distinct()->pluck('reward_type')->values();

        return view('admin.rewards.index', compact(
            'ledger',
            'pendingPayouts',
            'completedPayouts',
            'pendingReferrals',
            'topReferrers',
            'rewardTypes',
        ));
    }

    /**
     * Full referral tree for a user (binary tree subtree + upline).
     */
    public function tree(User $user, BinaryTreeService $binaryTreeService)
    {
        $rootNode = BinaryTree::where('user_id', $user->id)->first();

        $tree = $rootNode ? $this->buildTree($rootNode) : null;

        $upline = $binaryTreeService->upline($user)
            ->map(fn (User $u) => [
                'user' => $u,
                'referrals_count' => $u->referralsReceived()->count(),
            ]);

        return view('admin.rewards.tree', [
            'root' => $user,
            'tree' => $tree,
            'upline' => $upline,
        ]);
    }

    /**
     * Recursively build a nested tree structure from a binary tree node.
     */
    protected function buildTree(BinaryTree $node): array
    {
        $user = $node->user;

        return [
            'user' => $user,
            'position' => $node->position,
            'level' => $node->level,
            'personal_volume' => (float) $node->personal_volume,
            'left_volume' => (float) $node->left_volume,
            'right_volume' => (float) $node->right_volume,
            'referrals_count' => $user?->referralsReceived()->count() ?? 0,
            'total_rewards' => $user ? (float) $user->rewards()->sum('amount') : 0.0,
            'balance' => $user ? (float) $user->balance : 0.0,
            'children' => [
                'left' => $node->leftChild()->first() ? $this->buildTree($node->leftChild()->first()) : null,
                'right' => $node->rightChild()->first() ? $this->buildTree($node->rightChild()->first()) : null,
            ],
        ];
    }
}