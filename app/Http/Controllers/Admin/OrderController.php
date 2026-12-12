<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\VendorCommissionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OrderController extends Controller
{
    public function index(Request $request): View
    {
        $query = Order::with(['user', 'items.product']);

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('search')) {
            $query->where(fn($q) => $q
                ->where('order_number', 'like', "%{$request->search}%")
                ->orWhereHas('user', fn($u) => $u->where('name', 'like', "%{$request->search}%"))
            );
        }

        $orders = $query->latest()->paginate(20)->withQueryString();

        return view('admin.orders.index', compact('orders'));
    }

    public function show(int $id): View
    {
        $order = Order::with(['user', 'items.product.images'])->findOrFail($id);
        return view('admin.orders.show', compact('order'));
    }

    public function updateStatus(Request $request, int $id): RedirectResponse
    {
        $request->validate([
            'status' => ['required', 'in:pending,processing,shipped,delivered,cancelled'],
            'payment_status' => ['nullable', 'in:unpaid,paid,refunded'],
        ]);

        $order = Order::findOrFail($id);
        $previousStatus = $order->status;
        $order->update([
            'status' => $request->status,
            'payment_status' => $request->input('payment_status', $order->payment_status),
        ]);

        // When an order transitions to delivered, compute vendor commissions.
        if ($request->status === 'delivered' && $previousStatus !== 'delivered') {
            app(VendorCommissionService::class)->processOrder($order);
        }

        return redirect()->route('admin.orders.show', $id)->with('success', 'Order status updated.');
    }
}