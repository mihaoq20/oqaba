<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">My Earnings &amp; Withdrawals</h2>
    </x-slot>
    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            @if(session('success'))
                <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-md text-sm">{{ session('success') }}</div>
            @endif
            @if(session('error'))
                <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-md text-sm">{{ session('error') }}</div>
            @endif

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <div class="bg-white shadow-sm rounded-lg p-5">
                    <p class="text-xs font-medium text-gray-500 uppercase">Pending Earnings</p>
                    <p class="mt-1 text-2xl font-bold text-gray-900">${{ number_format($stats['pending'], 2) }}</p>
                </div>
                <div class="bg-white shadow-sm rounded-lg p-5">
                    <p class="text-xs font-medium text-gray-500 uppercase">Reserved</p>
                    <p class="mt-1 text-2xl font-bold text-yellow-600">${{ number_format($stats['reserved'], 2) }}</p>
                </div>
                <div class="bg-white shadow-sm rounded-lg p-5">
                    <p class="text-xs font-medium text-gray-500 uppercase">Available</p>
                    <p class="mt-1 text-2xl font-bold text-green-600">${{ number_format($stats['available'], 2) }}</p>
                </div>
                <div class="bg-white shadow-sm rounded-lg p-5">
                    <p class="text-xs font-medium text-gray-500 uppercase">Total Earned</p>
                    <p class="mt-1 text-2xl font-bold text-indigo-600">${{ number_format($stats['total'], 2) }}</p>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <!-- Withdrawal form -->
                <div class="bg-white shadow-sm rounded-lg p-5">
                    <h3 class="text-lg font-semibold text-gray-800 mb-4">Request Withdrawal</h3>
                    <form method="POST" action="{{ route('seller.commission.withdraw') }}" class="space-y-4">
                        @csrf
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Amount ($)</label>
                            <input type="number" step="0.01" min="1" name="amount" required
                                class="w-full border-gray-300 rounded-md shadow-sm focus:border-indigo-500 focus:ring-indigo-500 text-sm">
                            @if($stats['min_withdrawal'] > 0)
                                <p class="mt-1 text-xs text-gray-500">Minimum withdrawal: ${{ number_format($stats['min_withdrawal'], 2) }}</p>
                            @endif
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Payment Method</label>
                            <select name="payment_method" required class="w-full border-gray-300 rounded-md shadow-sm focus:border-indigo-500 focus:ring-indigo-500 text-sm">
                                <option value="bank">Bank Transfer</option>
                                <option value="wallet">Digital Wallet</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Account Info</label>
                            <input type="text" name="account_info" required placeholder="IBAN / account number / wallet ID"
                                class="w-full border-gray-300 rounded-md shadow-sm focus:border-indigo-500 focus:ring-indigo-500 text-sm">
                        </div>
                        <button type="submit" class="w-full px-4 py-2 bg-indigo-600 text-white text-sm font-medium rounded-md hover:bg-indigo-700 transition">Submit Request</button>
                    </form>
                </div>

                <!-- Recent withdrawals -->
                <div class="lg:col-span-2 bg-white shadow-sm rounded-lg overflow-hidden">
                    <div class="px-5 py-4 border-b border-gray-100">
                        <h3 class="text-lg font-semibold text-gray-800">Recent Withdrawal Requests</h3>
                    </div>
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Date</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Amount</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Method</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200">
                            @forelse($withdrawals as $w)
                            <tr class="hover:bg-gray-50">
                                <td class="px-6 py-4 text-sm text-gray-500">{{ $w->created_at->format('M d, Y') }}</td>
                                <td class="px-6 py-4 text-sm font-medium text-gray-900">${{ number_format($w->amount, 2) }}</td>
                                <td class="px-6 py-4 text-sm text-gray-600">{{ $w->payment_method }}</td>
                                <td class="px-6 py-4">
                                    @if($w->status === 'pending')
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-yellow-100 text-yellow-800">Pending</span>
                                    @elseif($w->status === 'paid')
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800">Paid</span>
                                    @else
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-800">Rejected</span>
                                    @endif
                                </td>
                            </tr>
                            @empty
                            <tr><td colspan="4" class="px-6 py-8 text-center text-sm text-gray-500">No withdrawal requests yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Earnings table -->
            <div class="bg-white shadow-sm rounded-lg overflow-hidden">
                <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between">
                    <h3 class="text-lg font-semibold text-gray-800">Earnings History</h3>
                    <span class="text-sm text-gray-500">Commission rate: {{ $stats['commission_percent'] }}%</span>
                </div>
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Date</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Order</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Product</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Sale Amount</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Commission</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Your Share</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        @forelse($earnings as $earning)
                        <tr class="hover:bg-gray-50">
                            <td class="px-6 py-4 text-sm text-gray-500">{{ $earning->created_at->format('M d, Y') }}</td>
                            <td class="px-6 py-4 text-sm text-gray-600">#{{ $earning->order_id }}</td>
                            <td class="px-6 py-4 text-sm font-medium text-gray-900">{{ $earning->product->name ?? '—' }}</td>
                            <td class="px-6 py-4 text-sm text-gray-600">${{ number_format($earning->sale_amount, 2) }}</td>
                            <td class="px-6 py-4 text-sm text-gray-600">${{ number_format($earning->commission, 2) }}</td>
                            <td class="px-6 py-4 text-sm font-medium text-green-700">${{ number_format($earning->vendor_share, 2) }}</td>
                            <td class="px-6 py-4">
                                @if($earning->isPending())
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-yellow-100 text-yellow-800">Pending</span>
                                @else
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800">Settled</span>
                                @endif
                            </td>
                        </tr>
                        @empty
                        <tr><td colspan="7" class="px-6 py-8 text-center text-sm text-gray-500">No earnings yet. Sales on your products will appear here.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $earnings->links() }}
        </div>
    </div>
</x-app-layout>