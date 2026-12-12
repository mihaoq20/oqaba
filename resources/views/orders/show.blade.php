<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Order #{{ $order->order_number }}</h2>
    </x-slot>
    <div class="py-12">
        <div class="max-w-3xl mx-auto sm:px-6 lg:px-8 space-y-6">
            <a href="{{ route('orders.index') }}" class="inline-flex items-center text-sm text-gray-500 hover:text-gray-700">&larr; Back to Orders</a>

            <div class="bg-white shadow-sm rounded-lg p-6">
                <div class="flex items-center justify-between mb-6">
                    <div>
                        <p class="text-sm text-gray-500">Placed on {{ $order->created_at->format('M d, Y H:i') }}</p>
                        @php
                            $statusColors = [
                                'pending' => 'bg-yellow-100 text-yellow-800',
                                'processing' => 'bg-blue-100 text-blue-800',
                                'shipped' => 'bg-indigo-100 text-indigo-800',
                                'delivered' => 'bg-green-100 text-green-800',
                                'cancelled' => 'bg-red-100 text-red-800',
                            ];
                        @endphp
                        <span class="inline-flex px-3 py-1 text-sm font-medium rounded-full {{ $statusColors[$order->status] ?? 'bg-gray-100 text-gray-800' }}">{{ ucfirst($order->status) }}</span>
                    </div>
                    <p class="text-lg font-semibold text-gray-900">${{ number_format($order->final_amount, 2) }}</p>
                </div>

                <h3 class="text-sm font-semibold text-gray-900 mb-3">Items</h3>
                <div class="divide-y divide-gray-200">
                    @foreach($order->items as $item)
                    <div class="py-3 flex items-center justify-between">
                        <div class="flex items-center gap-3">
                            @if($item->product && $item->product->images->isNotEmpty())
                                <img src="{{ asset('storage/' . $item->product->images->first()->path) }}" alt="" class="h-12 w-12 object-cover rounded-md">
                            @endif
                            <div>
                                <p class="text-sm font-medium text-gray-900">{{ $item->product->name ?? 'Product' }}</p>
                                <p class="text-xs text-gray-500">Qty: {{ $item->quantity }}</p>
                            </div>
                        </div>
                        <p class="text-sm font-medium text-gray-900">${{ number_format($item->total_price, 2) }}</p>
                    </div>
                    @endforeach
                </div>

                <div class="mt-6 pt-4 border-t border-gray-200 space-y-1">
                    <div class="flex justify-between text-sm">
                        <span class="text-gray-600">Subtotal</span>
                        <span class="font-medium">${{ number_format($order->total_amount, 2) }}</span>
                    </div>
                    @if(($order->discount_amount ?? 0) > 0)
                    <div class="flex justify-between text-sm">
                        <span class="text-gray-600">Discount</span>
                        <span class="font-medium text-green-600">-${{ number_format($order->discount_amount, 2) }}</span>
                    </div>
                    @endif
                    <div class="flex justify-between text-base font-semibold mt-3 pt-3 border-t border-gray-200">
                        <span>Total</span>
                        <span>${{ number_format($order->final_amount, 2) }}</span>
                    </div>
                </div>
            </div>

            @if($order->shipping_address)
            <div class="bg-white shadow-sm rounded-lg p-6">
                <h3 class="text-sm font-semibold text-gray-900 mb-3">Shipping Address</h3>
                <p class="text-sm text-gray-600 whitespace-pre-line">{{ $order->shipping_address }}</p>
                @if($order->shipping_phone)
                <p class="text-sm text-gray-600 mt-1">Phone: {{ $order->shipping_phone }}</p>
                @endif
            </div>
            @endif

            @if($order->notes)
            <div class="bg-white shadow-sm rounded-lg p-6">
                <h3 class="text-sm font-semibold text-gray-900 mb-3">Notes</h3>
                <p class="text-sm text-gray-600 whitespace-pre-line">{{ $order->notes }}</p>
            </div>
            @endif
        </div>
    </div>
</x-app-layout>