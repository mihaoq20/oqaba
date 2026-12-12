<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Admin Dashboard</h2>
    </x-slot>
    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <div class="bg-white shadow-sm rounded-lg p-6">
                    <p class="text-sm text-gray-500">Total Users</p>
                    <p class="text-2xl font-bold text-gray-900 mt-1">{{ number_format($total_users) }}</p>
                </div>
                <div class="bg-white shadow-sm rounded-lg p-6">
                    <p class="text-sm text-gray-500">Total Products</p>
                    <p class="text-2xl font-bold text-gray-900 mt-1">{{ number_format($total_products) }}</p>
                </div>
                <div class="bg-white shadow-sm rounded-lg p-6">
                    <p class="text-sm text-gray-500">Total Orders</p>
                    <p class="text-2xl font-bold text-gray-900 mt-1">{{ number_format($total_orders) }}</p>
                </div>
                <div class="bg-white shadow-sm rounded-lg p-6">
                    <p class="text-sm text-gray-500">Total Revenue</p>
                    <p class="text-2xl font-bold text-green-600 mt-1">${{ number_format($total_revenue, 2) }}</p>
                </div>
            </div>
            @if($pending_orders > 0)
            <div class="bg-yellow-50 border border-yellow-200 rounded-lg p-4">
                <p class="text-sm text-yellow-800">⚠️ You have <strong>{{ $pending_orders }}</strong> pending order(s) that need attention.</p>
            </div>
            @endif
            <div class="bg-white shadow-sm rounded-lg">
                <div class="px-6 py-4 border-b"><h3 class="text-lg font-semibold text-gray-900">Recent Orders</h3></div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Order #</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Customer</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Amount</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Status</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Date</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200">
                            @forelse($recent_orders as $order)
                            <tr class="hover:bg-gray-50">
                                <td class="px-6 py-4 text-sm font-medium text-gray-900">{{ $order->order_number }}</td>
                                <td class="px-6 py-4 text-sm text-gray-600">{{ $order->user?->name ?? 'N/A' }}</td>
                                <td class="px-6 py-4 text-sm text-gray-600">${{ number_format($order->final_amount, 2) }}</td>
                                <td class="px-6 py-4">
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium
                                        @if($order->status === 'pending') bg-yellow-100 text-yellow-800
                                        @elseif($order->status === 'processing') bg-blue-100 text-blue-800
                                        @elseif($order->status === 'shipped') bg-indigo-100 text-indigo-800
                                        @elseif($order->status === 'delivered') bg-green-100 text-green-800
                                        @else bg-red-100 text-red-800 @endif">{{ ucfirst($order->status) }}</span>
                                </td>
                                <td class="px-6 py-4 text-sm text-gray-500">{{ $order->created_at->format('M d, Y') }}</td>
                            </tr>
                            @empty
                            <tr><td colspan="5" class="px-6 py-4 text-sm text-gray-500 text-center">No orders yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
                <a href="{{ route('admin.products.index') }}" class="bg-white shadow-sm rounded-lg p-4 text-center hover:bg-gray-50 transition">
                    <span class="text-2xl">📦</span><p class="text-sm font-medium text-gray-700 mt-2">Products</p>
                </a>
                <a href="{{ route('admin.categories.index') }}" class="bg-white shadow-sm rounded-lg p-4 text-center hover:bg-gray-50 transition">
                    <span class="text-2xl">🏷️</span><p class="text-sm font-medium text-gray-700 mt-2">Categories</p>
                </a>
                <a href="{{ route('admin.users.index') }}" class="bg-white shadow-sm rounded-lg p-4 text-center hover:bg-gray-50 transition">
                    <span class="text-2xl">👥</span><p class="text-sm font-medium text-gray-700 mt-2">Users</p>
                </a>
                <a href="{{ route('admin.settings.index') }}" class="bg-white shadow-sm rounded-lg p-4 text-center hover:bg-gray-50 transition">
                    <span class="text-2xl">⚙️</span><p class="text-sm font-medium text-gray-700 mt-2">Settings</p>
                </a>
            </div>
        </div>
    </div>
</x-app-layout>