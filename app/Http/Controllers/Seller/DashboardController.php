<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Product;
use Illuminate\View\View;

class DashboardController extends Controller
{
    /**
     * Display the seller dashboard.
     */
    public function index(): View
    {
        $sellerId = auth()->id();

        $stats = [
            'total_products' => Product::where('seller_id', $sellerId)->count(),
            'active_products' => Product::where('seller_id', $sellerId)->where('is_active', true)->count(),
            'total_orders' => Order::whereHas('items.product', fn($q) => $q->where('seller_id', $sellerId))->count(),
            'total_revenue' => Order::where('payment_status', 'paid')
                ->whereHas('items.product', fn($q) => $q->where('seller_id', $sellerId))
                ->sum('final_amount'),
            'recent_orders' => Order::with('user')
                ->whereHas('items.product', fn($q) => $q->where('seller_id', $sellerId))
                ->latest()
                ->take(5)
                ->get(),
        ];

        return view('seller.dashboard', $stats);
    }
}