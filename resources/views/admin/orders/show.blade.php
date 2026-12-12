<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Order #{{ $order->order_number }}</h2>
    </x-slot>
    <div class="py-12">
        <div class="max-w-5xl mx-auto sm:px-6 lg:px-8 space-y-6">
            <a href="{{ route('admin.orders.index') }}" class="inline-flex items-center text-sm text-gray-500 hover:text-gray-700">&larr; Back to Orders</a>
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <div class="lg:col-span-2 space-y-6">
                    <div class="bg-white shadow-sm rounded-lg p-6">
                        <h3 class="text-lg font-semibold text-gray-800 mb-4">Items</h3>
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Product</th>
                                    <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase">Qty</th>
                                    <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase">Price</th>
                                    <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase">Total</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200">
                                @forelse($order->items as $item)
                                <tr>
                                    <td class="px-4 py-3 text-sm text-gray-900">{{ $item->product?->name ?? 'Product' }}</td>
                                    <td class="px-4 py-3 text-sm text-gray-600 text-right">{{ $item->quantity }}</td>
                                    <td class="px-4 py-3 text-sm text-gray-600 text-right">${{ number_format($item->unit_price, 2) }}</td>
                                    <td class="px-4 py-3 text-sm font-medium text-gray-900 text-right">${{ number_format($item->subtotal, 2) }}</td>
                                </tr>
                                @empty
                                <tr><td colspan="4" class="px-4 py-6 text-center text-sm text-gray-500">No items.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                        <div class="mt-4 pt-4 border-t border-gray-200 space-y-1 text-sm">
                            <div class="flex justify-between"><span class="text-gray-500">Subtotal</span><span>${{ number_format($order->subtotal, 2) }}</span></div>
                            <div class="flex justify-between"><span class="text-gray-500">Shipping</span><span>${{ number_format($order->shipping_cost, 2) }}</span></div>
                            <div class="flex justify-between"><span class="text-gray-500">Discount</span><span>-${{ number_format($order->discount_amount, 2) }}</span></div>
                            <div class="flex justify-between font-semibold text-gray-900"><span>Total</span><span>${{ number_format($order->final_amount, 2) }}</span></div>
                        </div>
                    </div>
                </div>
                <div class="space-y-6">
                    <div class="bg-white shadow-sm rounded-lg p-6">
                        <h3 class="text-lg font-semibold text-gray-800 mb-4">Status</h3>
                        <form method="POST" action="{{ route('admin.orders.updateStatus', $order->id) }}" class="space-y-4">
                            @csrf @method('PATCH')
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">Update Status</label>
                                <select name="status" class="w-full border-gray-300 rounded-md shadow-sm focus:border-indigo-500 focus:ring-indigo-500 text-sm">
                                    @foreach(['pending','processing','shipped','delivered','cancelled'] as $s)
                                        <option value="{{ $s }}" @selected($order->status === $s)>{{ ucfirst($s) }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <button type="submit" class="w-full px-4 py-2 bg-indigo-600 text-white text-sm font-medium rounded-md hover:bg-indigo-700 transition">Update Status</button>
                        </form>
                    </div>
                    <div class="bg-white shadow-sm rounded-lg p-6">
                        <h3 class="text-lg font-semibold text-gray-800 mb-4">Customer</h3>
                        <div class="space-y-2 text-sm">
                            <p><span class="text-gray-500">Name:</span> {{ $order->user?->name ?? 'Guest' }}</p>
                            <p><span class="text-gray-500">Email:</span> {{ $order->user?->email ?? '—' }}</p>
                            <p><span class="text-gray-500">Phone:</span> {{ $order->user?->phone ?? '—' }}</p>
                            <p><span class="text-gray-500">Address:</span> {{ $order->shipping_address ?? '—' }}</p>
                            <p><span class="text-gray-500">Payment:</span> {{ ucfirst($order->payment_method ?? '—') }}</p>
                            <p><span class="text-gray-500">Placed:</span> {{ $order->created_at->format('M d, Y H:i') }}</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>