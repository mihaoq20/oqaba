<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">Vendor Withdrawals</h2>
            <a href="{{ route('admin.vendors.index') }}" class="px-4 py-2 bg-gray-100 text-gray-700 text-sm font-medium rounded-md hover:bg-gray-200 transition">Back to Vendors</a>
        </div>
    </x-slot>
    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            @if(session('success'))
                <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-md text-sm">{{ session('success') }}</div>
            @endif

            <div class="bg-white shadow-sm rounded-lg p-4">
                <form method="GET" action="{{ route('admin.vendors.withdrawals') }}" class="flex flex-wrap gap-3 items-end">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Status</label>
                        <select name="status" class="border-gray-300 rounded-md shadow-sm focus:border-indigo-500 focus:ring-indigo-500 text-sm">
                            <option value="">All</option>
                            <option value="pending" @selected(request('status') === 'pending')>Pending</option>
                            <option value="paid" @selected(request('status') === 'paid')>Paid</option>
                            <option value="rejected" @selected(request('status') === 'rejected')>Rejected</option>
                        </select>
                    </div>
                    <button type="submit" class="px-4 py-2 bg-gray-100 text-gray-700 text-sm font-medium rounded-md hover:bg-gray-200 transition">Filter</button>
                </form>
            </div>

            <div class="bg-white shadow-sm rounded-lg overflow-hidden">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Vendor</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Amount</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Method</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Account Info</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Status</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Requested</th>
                            <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        @forelse($withdrawals as $w)
                        <tr class="hover:bg-gray-50">
                            <td class="px-6 py-4">
                                <p class="text-sm font-medium text-gray-900">{{ $w->user->name ?? '—' }}</p>
                                <p class="text-xs text-gray-500">{{ $w->user->email ?? '' }}</p>
                            </td>
                            <td class="px-6 py-4 text-sm font-medium text-gray-900">${{ number_format($w->amount, 2) }}</td>
                            <td class="px-6 py-4 text-sm text-gray-600">{{ $w->payment_method }}</td>
                            <td class="px-6 py-4 text-sm text-gray-600 max-w-[220px] truncate" title="{{ $w->account_info }}">{{ $w->account_info }}</td>
                            <td class="px-6 py-4">
                                @if($w->status === 'pending')
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-yellow-100 text-yellow-800">Pending</span>
                                @elseif($w->status === 'paid')
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800">Paid</span>
                                @else
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-800">Rejected</span>
                                @endif
                                @if($w->admin_note)
                                    <p class="mt-1 text-xs text-gray-500">{{ $w->admin_note }}</p>
                                @endif
                            </td>
                            <td class="px-6 py-4 text-sm text-gray-500">{{ $w->created_at->format('M d, Y') }}</td>
                            <td class="px-6 py-4 text-right whitespace-nowrap">
                                @if($w->status === 'pending')
                                    <form method="POST" action="{{ route('admin.vendors.withdrawals.approve', $w->id) }}" class="inline">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" class="text-sm text-green-600 hover:text-green-800">Approve</button>
                                    </form>
                                    <form method="POST" action="{{ route('admin.vendors.withdrawals.reject', $w->id) }}" class="inline ms-3">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="admin_note" value="Rejected by admin.">
                                        <button type="submit" class="text-sm text-red-600 hover:text-red-800">Reject</button>
                                    </form>
                                @else
                                    <span class="text-sm text-gray-400">—</span>
                                @endif
                            </td>
                        </tr>
                        @empty
                        <tr><td colspan="7" class="px-6 py-8 text-center text-sm text-gray-500">No withdrawal requests found.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $withdrawals->links() }}
        </div>
    </div>
</x-app-layout>