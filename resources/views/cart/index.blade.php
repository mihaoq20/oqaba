<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ __('Shopping Cart') }}</h2>
    </x-slot>
    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            @if($cart && $cart->items->count() > 0)
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                    <!-- Cart Items -->
                    <div class="lg:col-span-2 space-y-4">
                        @foreach($cart->items as $item)
                            <div class="bg-white shadow-sm sm:rounded-lg p-4 flex items-center gap-4">
                                <div class="w-20 h-20 bg-gray-100 rounded-md overflow-hidden flex-shrink-0">
                                    @if($item->product->images->isNotEmpty())
                                        <img src="{{ $item->product->images->first()->url }}" alt="{{ $item->product->name }}" class="w-full h-full object-cover">
                                    @else
                                        <div class="w-full h-full flex items-center justify-center text-gray-400 text-xs">No image</div>
                                    @endif
                                </div>
                                <div class="flex-1 min-w-0">
                                    <h3 class="text-sm font-medium text-gray-900 truncate">{{ $item->product->name }}</h3>
                                    <p class="text-sm text-gray-500">${{ number_format($item->product->price, 2) }} each</p>
                                </div>
                                <div class="flex items-center gap-2">
                                    <form method="POST" action="{{ route('cart.update', $item) }}" class="flex items-center gap-1">
                                        @csrf
                                        @method('PATCH')
                                        <input type="number" name="quantity" value="{{ $item->quantity }}" min="1" max="{{ $item->product->stock }}"
                                               class="w-16 border-gray-300 rounded-md shadow-sm focus:border-indigo-500 focus:ring-indigo-500 text-sm px-2 py-1">
                                        <button type="submit" class="text-sm text-indigo-600 hover:text-indigo-800">Update</button>
                                    </form>
                                </div>
                                <div class="text-right">
                                    <p class="text-sm font-semibold text-gray-900">${{ number_format($item->product->price * $item->quantity, 2) }}</p>
                                </div>
                                <form method="POST" action="{{ route('cart.destroy', $item) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-red-500 hover:text-red-700 text-sm">Remove</button>
                                </form>
                            </div>
                        @endforeach
                    </div>
                    <!-- Summary -->
                    <div class="bg-white shadow-sm sm:rounded-lg p-6 h-fit">
                        <h3 class="text-lg font-semibold text-gray-900 mb-4">Order Summary</h3>
                        <div class="space-y-2 text-sm">
                            <div class="flex justify-between"><span class="text-gray-600">Subtotal</span><span class="font-medium">${{ number_format($cart->items->sum(fn($i) => $i->product->price * $i->quantity), 2) }}</span></div>
                            <div class="flex justify-between"><span class="text-gray-600">Shipping</span><span class="font-medium">Free</span></div>
                            <hr class="my-3">
                            <div class="flex justify-between text-base font-bold"><span>Total</span><span>${{ number_format($cart->items->sum(fn($i) => $i->product->price * $i->quantity), 2) }}</span></div>
                        </div>
                        <a href="{{ route('checkout.create') }}" class="mt-6 block w-full bg-indigo-600 hover:bg-indigo-700 text-white font-medium py-3 px-4 rounded-md text-center transition duration-150 ease-in-out">
                            Proceed to Checkout
                        </a>
                    </div>
                </div>
            @else
                <div class="bg-white shadow-sm sm:rounded-lg p-12 text-center">
                    <svg class="mx-auto h-12 w-12 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z" /></svg>
                    <h3 class="mt-3 text-sm font-medium text-gray-900">Your cart is empty</h3>
                    <p class="mt-1 text-sm text-gray-500">Add some products to get started.</p>
                    <a href="{{ route('store.index') }}" class="mt-4 inline-block bg-indigo-600 hover:bg-indigo-700 text-white font-medium py-2 px-4 rounded-md text-sm transition duration-150 ease-in-out">Browse Products</a>
                </div>
            @endif
        </div>
    </div>
</x-app-layout>