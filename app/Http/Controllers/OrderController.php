<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Illuminate\View\View;

class OrderController extends Controller
{
    /**
     * Display the user's orders.
     */
    public function index(): View
    {
        $orders = Order::where('user_id', auth()->id())
            ->with('items.product')
            ->latest()
            ->paginate(10);

        return view('orders.index', compact('orders'));
    }

    /**
     * Display a single order.
     */
    public function show(int $id): View
    {
        $order = Order::where('user_id', auth()->id())
            ->with('items.product.images')
            ->findOrFail($id);

        return view('orders.show', compact('order'));
    }
}