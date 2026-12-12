<?php

namespace App\Http\Controllers;

use App\Models\Cart;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class CheckoutController extends Controller
{
    /**
     * Display the checkout page.
     */
    public function create(): View
    {
        $cart = Cart::where('user_id', auth()->id())->with('items.product.images')->first();

        if (! $cart || $cart->items->isEmpty()) {
            return redirect()->route('cart.index')->with('error', 'Your cart is empty.');
        }

        $total = $cart->items->sum(fn($item) => $item->product->effective_price * $item->quantity);

        return view('checkout.index', compact('cart', 'total'));
    }

    /**
     * Process the order.
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'shipping_address' => ['required', 'string', 'max:500'],
            'shipping_phone' => ['required', 'string', 'max:20'],
            'payment_method' => ['required', 'in:cash,cart,online'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $cart = Cart::where('user_id', auth()->id())->with('items.product')->first();

        if (! $cart || $cart->items->isEmpty()) {
            return redirect()->route('cart.index')->with('error', 'Your cart is empty.');
        }

        // Verify stock for all items
        foreach ($cart->items as $item) {
            if ($item->quantity > $item->product->stock) {
                return redirect()->back()->with('error', "Insufficient stock for {$item->product->name}.");
            }
        }

        $total = $cart->items->sum(fn($item) => $item->product->effective_price * $item->quantity);

        $order = DB::transaction(function () use ($cart, $request, $total) {
            // Create order
            $order = Order::create([
                'order_number' => 'ORD-' . strtoupper(uniqid()),
                'user_id' => auth()->id(),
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

            // Create order items & decrement stock
            foreach ($cart->items as $item) {
                OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $item->product_id,
                    'quantity' => $item->quantity,
                    'price' => $item->product->effective_price,
                    'total_price' => $item->product->effective_price * $item->quantity,
                ]);

                // Decrement stock
                Product::where('id', $item->product_id)
                    ->decrement('stock', $item->quantity);
            }

            // Clear cart
            $cart->items()->delete();

            return $order;
        });

        return redirect()->route('orders.show', $order->id)
            ->with('success', 'Order placed successfully!');
    }
}