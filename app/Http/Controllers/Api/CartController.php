<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreCartItemRequest;
use App\Http\Requests\Api\UpdateCartItemRequest;
use App\Models\Cart;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CartController extends Controller
{
    /**
     * Resolve (or create) the cart for the given user.
     */
    protected function getCart(User $user): Cart
    {
        return Cart::where('user_id', $user->id)->first() ?? Cart::create(['user_id' => $user->id]);
    }

    /**
     * Serialize a cart into a JSON-safe payload.
     */
    protected function payload(Cart $cart): array
    {
        $cart->load('items.product.images');

        return [
            'items' => $cart->items,
            'total' => round($cart->items->sum(fn ($i) => $i->product->effective_price * $i->quantity), 2),
            'total_quantity' => $cart->items->sum('quantity'),
        ];
    }

    /**
     * Show the authenticated user's cart.
     */
    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->payload($this->getCart($request->user()))]);
    }

    /**
     * Add a product to the cart (or increase its quantity).
     */
    public function store(StoreCartItemRequest $request): JsonResponse
    {
        $user = $request->user();
        $product = $request->product();

        if (! $product->isInStock()) {
            return response()->json(['message' => 'This product is out of stock.'], 422);
        }

        $cart = $this->getCart($user);
        $existing = $cart->items()->where('product_id', $product->id)->first();
        $quantity = (int) $request->quantity;

        if ($existing) {
            $newQty = $existing->quantity + $quantity;
            if ($newQty > $product->stock) {
                return response()->json(['message' => 'Insufficient stock available.'], 422);
            }
            $existing->update(['quantity' => $newQty]);
        } elseif ($quantity > $product->stock) {
            return response()->json(['message' => 'Insufficient stock available.'], 422);
        } else {
            $cart->items()->create(['product_id' => $product->id, 'quantity' => $quantity]);
        }

        return response()->json(['data' => $this->payload($this->getCart($user))]);
    }

    /**
     * Update the quantity of a cart item.
     */
    public function update(UpdateCartItemRequest $request, int $itemId): JsonResponse
    {
        $user = $request->user();
        $cart = $this->getCart($user);
        $item = $cart->items()->where('id', $itemId)->firstOrFail();

        if ((int) $request->quantity > $item->product->stock) {
            return response()->json(['message' => 'Insufficient stock available.'], 422);
        }

        $item->update(['quantity' => (int) $request->quantity]);

        return response()->json(['data' => $this->payload($this->getCart($user))]);
    }

    /**
     * Remove a cart item.
     */
    public function destroy(Request $request, int $itemId): JsonResponse
    {
        $user = $request->user();
        $cart = $this->getCart($user);
        $item = $cart->items()->where('id', $itemId)->firstOrFail();
        $item->delete();

        return response()->json(['data' => $this->payload($this->getCart($user))]);
    }
}
