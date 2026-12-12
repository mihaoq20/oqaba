<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Rewards</h2>
    </x-slot>
    <div class="py-12">
        <div class="max-w-3xl mx-auto sm:px-6 lg:px-8 space-y-6">
            <div class="bg-white shadow-sm rounded-lg p-6 text-center">
                <p class="text-sm text-gray-500 mb-1">Available Points</p>
                <p class="text-4xl font-bold text-indigo-600">{{ $points ?? 0 }}</p>
            </div>

            <div class="bg-white shadow-sm rounded-lg p-6">
                <h3 class="text-base font-semibold text-gray-900 mb-4">Points History</h3>
                @if($rewards->count())
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Date</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Reason</th>
                            <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase">Points</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        @foreach($rewards as $reward)
                        <tr>
                            <td class="px-4 py-3 text-sm text-gray-600">{{ $reward->created_at->format('M d, Y') }}</td>
                            <td class="px-4 py-3 text-sm text-gray-900">{{ $reward->reason ?? 'Reward' }}</td>
                            <td class="px-4 py-3 text-right text-sm font-medium {{ $reward->points >= 0 ? 'text-green-600' : 'text-red-600' }}">
                                {{ $reward->points >= 0 ? '+' : '' }}{{ $reward->points }}
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
                {{ $rewards->links() }}
                @else
                <p class="text-sm text-gray-500 text-center py-4">No rewards yet. Earn points by making purchases and referring friends!</p>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>