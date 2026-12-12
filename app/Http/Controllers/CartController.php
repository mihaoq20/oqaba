<?php

namespace App\Http\Controllers;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CartController extends Controller
{
    /**
     * Get or create the user's cart.
     */
    protected function getCart(): Cart
    {
        $cart = Cart::where('user_id', auth()->id())->first();

        if (! $cart) {
            $cart = Cart::create(['user_id' => auth()->id()]);
        }

        return $cart;
    }

    /**
     * Display the cart.
     */
    public function index(): View
    {
        $cart = $this->getCart();
        $cart->load('items.product.images');

        $total = $cart->items->sum(fn($item) => $item->product->effective_price * $item->quantity);

        return view('cart.index', compact('cart', 'total'));
    }

    /**
     * Add a product to the cart.
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'product_id' => ['required', 'exists:products,id'],
            'quantity' => ['required', 'integer', 'min:1'],
        ]);

        $product = Product::findOrFail($request->product_id);

        if (! $product->isInStock()) {
            return redirect()->back()->with('error', 'This product is out of stock.');
        }

        $cart = $this->getCart();

        $existingItem = $cart->items()->where('product_id', $product->id)->first();

        if ($existingItem) {
            $newQty = $existingItem->quantity + $request->quantity;
            if ($newQty > $product->stock) {
                return redirect()->back()->with('error', 'Insufficient stock available.');
            }
            $existingItem->update(['quantity' => $newQty]);
        } else {
            if ($request->quantity > $product->stock) {
                return redirect()->back()->with('error', 'Insufficient stock available.');
            }
            $cart->items()->create([
                'product_id' => $product->id,
                'quantity' => $request->quantity,
            ]);
        }

        return redirect()->route('cart.index')->with('success', 'Product added to cart.');
    }

    /**
     * Update a cart item quantity.
     */
    public function update(Request $request, int $itemId): RedirectResponse
    {
        $request->validate(['quantity' => ['required', 'integer', 'min:1']]);

        $cart = $this->getCart();
        $item = $cart->items()->where('id', $itemId)->firstOrFail();

        if ($item->quantity > $item->product->stock) {
            return redirect()->back()->with('error', 'Insufficient stock available.');
        }

        $item->update(['quantity' => $request->quantity]);

        return redirect()->route('cart.index')->with('success', 'Cart updated.');
    }

    /**
     * Remove an item from the cart.
     */
    public function destroy(int $itemId): RedirectResponse
    {
        $cart = $this->getCart();
        $item = $cart->items()->where('id', $itemId)->firstOrFail();
        $item->delete();

        return redirect()->route('cart.index')->with('success', 'Item removed from cart.');
    }
}