<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\CheckoutRequest;
use App\Models\Cart;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class CheckoutController extends Controller
{
    /**
     * Convert the authenticated user's cart into an order.
     */
    public function store(CheckoutRequest $request): JsonResponse
    {
        $user = $request->user();
        $cart = Cart::where('user_id', $user->id)->with('items.product')->first();

        if (! $cart || $cart->items->isEmpty()) {
            return response()->json(['message' => 'Your cart is empty.'], 422);
        }

        foreach ($cart->items as $item) {
            if ($item->quantity > $item->product->stock) {
                return response()->json(['message' => "Insufficient stock for {$item->product->name}."], 422);
            }
        }

        $total = $cart->items->sum(fn ($i) => $i->product->effective_price * $i->quantity);

        $order = DB::transaction(function () use ($cart, $request, $user, $total) {
            $order = Order::create([
                'order_number' => 'ORD-'.strtoupper(uniqid()),
                'user_id' => $user->id,
                'total_amount' => $total,
                'discount_amount' => 0,
                'final_amount' => $total,
                'status' => 'pending',
                'payment_method' => $request->payment_method,
                'payment_status' => 'pending',
                'shipping_address' => $request->shipping_address,
                'shipping_phone' => $request->shipping_phone,
                'notes' => $request->notes,
            ]);

            foreach ($cart->items as $item) {
                OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $item->product_id,
                    'quantity' => $item->quantity,
                    'price' => $item->product->effective_price,
                    'total_price' => $item->product->effective_price * $item->quantity,
                ]);

                Product::where('id', $item->product_id)->decrement('stock', $item->quantity);
            }

            $cart->items()->delete();

            return $order;
        });

        return response()->json(['data' => $order->load('items.product')], 201);
    }
}
