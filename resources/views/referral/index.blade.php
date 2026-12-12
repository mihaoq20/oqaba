<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Referral Program</h2>
    </x-slot>
    <div class="py-12">
        <div class="max-w-3xl mx-auto sm:px-6 lg:px-8 space-y-6">
            <div class="bg-white shadow-sm rounded-lg p-6 text-center">
                <h3 class="text-lg font-semibold text-gray-900 mb-2">Earn rewards by referring friends</h3>
                <p class="text-sm text-gray-600 mb-6">Share your referral link. When a friend signs up and makes their first purchase, you both earn a reward.</p>
                <div class="flex items-center gap-2 bg-gray-50 rounded-md p-3">
                    <input type="text" readonly value="{{ $referralLink }}" class="flex-1 text-sm text-gray-700 bg-transparent focus:outline-none">
                    <button onclick="navigator.clipboard.writeText('{{ $referralLink }}'); this.textContent='Copied!'" class="px-4 py-2 bg-indigo-600 text-white text-sm font-medium rounded-md hover:bg-indigo-700 transition">Copy</button>
                </div>
            </div>
            <div class="bg-white shadow-sm rounded-lg p-6">
                <h3 class="text-base font-semibold text-gray-900 mb-4">Your Referrals</h3>
                @if($referrals->count())
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Name</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Joined</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        @foreach($referrals as $ref)
                        <tr>
                            <td class="px-4 py-3 text-sm text-gray-900">{{ $ref->name }}</td>
                            <td class="px-4 py-3 text-sm text-gray-600">{{ $ref->created_at->format('M d, Y') }}</td>
                            <td class="px-4 py-3 text-sm">
                                @if($ref->has_purchased)
                                    <span class="inline-flex px-2 py-1 text-xs font-medium rounded-full bg-green-100 text-green-800">Converted</span>
                                @else
                                    <span class="inline-flex px-2 py-1 text-xs font-medium rounded-full bg-yellow-100 text-yellow-800">Pending</span>
                                @endif
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
                {{ $referrals->links() }}
                @else
                <p class="text-sm text-gray-500 text-center py-4">No referrals yet. Share your link to get started!</p>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>