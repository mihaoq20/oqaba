<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class OrderController extends Controller
{
    /**
     * List the authenticated user's orders.
     * Uses select() scoping to avoid loading unnecessary columns.
     */
    public function index(Request $request): LengthAwarePaginator
    {
        return Order::select([
            'id', 'order_number', 'user_id', 'total_amount',
            'discount_amount', 'final_amount', 'status',
            'payment_method', 'payment_status', 'created_at',
        ])
            ->where('user_id', $request->user()->id)
            ->with(['items:id,order_id,product_id,quantity,price,total_price', 'items.product:id,name,slug'])
            ->latest()
            ->paginate((int) min(max($request->input('per_page', 10), 1), 100))
            ->withQueryString();
    }

    /**
     * Show a single one of the authenticated user's orders.
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $order = Order::where('user_id', $request->user()->id)
            ->with(['items.product:id,name,slug,price,discount_price', 'items.product.images:id,product_id,url,sort_order'])
            ->findOrFail($id);

        return response()->json(['data' => $order]);
    }
}
