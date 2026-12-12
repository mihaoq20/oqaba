<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ __('Checkout') }}</h2>
    </x-slot>
    <div class="py-12">
        <div class="max-w-3xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white shadow-sm sm:rounded-lg p-6">
                <form method="POST" action="{{ route('checkout.store') }}" class="space-y-6">
                    @csrf
                    <div>
                        <h3 class="text-lg font-semibold text-gray-900 mb-4">Shipping Information</h3>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label for="full_name" class="block text-sm font-medium text-gray-700 mb-1">Full Name</label>
                                <input type="text" name="full_name" id="full_name" value="{{ old('full_name', auth()->user()->name) }}" required class="w-full border-gray-300 rounded-md shadow-sm focus:border-indigo-500 focus:ring-indigo-500 text-sm">
                                @error('full_name')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label for="phone" class="block text-sm font-medium text-gray-700 mb-1">Phone</label>
                                <input type="tel" name="phone" id="phone" value="{{ old('phone') }}" required class="w-full border-gray-300 rounded-md shadow-sm focus:border-indigo-500 focus:ring-indigo-500 text-sm">
                                @error('phone')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                            </div>
                            <div class="sm:col-span-2">
                                <label for="address" class="block text-sm font-medium text-gray-700 mb-1">Address</label>
                                <textarea name="address" id="address" rows="3" required class="w-full border-gray-300 rounded-md shadow-sm focus:border-indigo-500 focus:ring-indigo-500 text-sm">{{ old('address') }}</textarea>
                                @error('address')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label for="city" class="block text-sm font-medium text-gray-700 mb-1">City</label>
                                <input type="text" name="city" id="city" value="{{ old('city') }}" required class="w-full border-gray-300 rounded-md shadow-sm focus:border-indigo-500 focus:ring-indigo-500 text-sm">
                                @error('city')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label for="postal_code" class="block text-sm font-medium text-gray-700 mb-1">Postal Code</label>
                                <input type="text" name="postal_code" id="postal_code" value="{{ old('postal_code') }}" class="w-full border-gray-300 rounded-md shadow-sm focus:border-indigo-500 focus:ring-indigo-500 text-sm">
                                @error('postal_code')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                            </div>
                        </div>
                    </div>

                    <div>
                        <h3 class="text-lg font-semibold text-gray-900 mb-4">Payment Method</h3>
                        <div class="space-y-3">
                            <label class="flex items-center p-3 border rounded-md cursor-pointer hover:bg-gray-50">
                                <input type="radio" name="payment_method" value="cod" checked class="text-indigo-600 focus:ring-indigo-500">
                                <span class="ms-3 text-sm font-medium text-gray-900">Cash on Delivery</span>
                            </label>
                            <label class="flex items-center p-3 border rounded-md cursor-pointer hover:bg-gray-50">
                                <input type="radio" name="payment_method" value="card" class="text-indigo-600 focus:ring-indigo-500">
                                <span class="ms-3 text-sm font-medium text-gray-900">Credit/Debit Card</span>
                            </label>
                        </div>
                        @error('payment_method')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                    </div>
                    <div class="border-t pt-4">
                        <h3 class="text-lg font-semibold text-gray-900 mb-3">Order Summary</h3>
                        <div class="space-y-2 text-sm">
                            @foreach($cart->items as $item)
                                <div class="flex justify-between">
                                    <span class="text-gray-600">{{ $item->product->name }} x {{ $item->quantity }}</span>
                                    <span class="font-medium">${{ number_format($item->product->price * $item->quantity, 2) }}</span>
                                </div>
                            @endforeach
                            <hr class="my-3">
                            <div class="flex justify-between text-base font-bold">
                                <span>Total</span>
                                <span>${{ number_format($cart->items->sum(fn($i) => $i->product->price * $i->quantity), 2) }}</span>
                            </div>
                        </div>
                    </div>
                    <button type="submit" class="w-full bg-indigo-600 hover:bg-indigo-700 text-white font-medium py-3 px-4 rounded-md transition duration-150 ease-in-out">Place Order</button>
                </form>
            </div>
        </div>
    </div>
</x-app-layout>