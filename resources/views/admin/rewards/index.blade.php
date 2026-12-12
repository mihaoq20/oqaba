<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('Rewards & Payouts') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">

            {{-- Summary cards --}}
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
                    <div class="text-sm font-medium text-gray-500">Pending Payouts</div>
                    <div class="mt-1 text-2xl font-semibold text-gray-900">
                        {{ number_format($pendingPayouts->total, 2) }}
                    </div>
                    <div class="text-xs text-gray-400 mt-1">{{ $pendingPayouts->count }} payout(s)</div>
                </div>

                <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
                    <div class="text-sm font-medium text-gray-500">Completed Payouts</div>
                    <div class="mt-1 text-2xl font-semibold text-green-600">
                        {{ number_format($completedPayouts->total, 2) }}
                    </div>
                    <div class="text-xs text-gray-400 mt-1">{{ $completedPayouts->count }} payout(s)</div>
                </div>

                <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
                    <div class="text-sm font-medium text-gray-500">Pending Referrals</div>
                    <div class="mt-1 text-2xl font-semibold text-amber-600">{{ $pendingReferrals }}</div>
                    <div class="text-xs text-gray-400 mt-1">awaiting completion</div>
                </div>

                <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
                    <div class="text-sm font-medium text-gray-500">Total Payouts</div>
                    <div class="mt-1 text-2xl font-semibold text-gray-900">
                        {{ number_format($pendingPayouts->total + $completedPayouts->total, 2) }}
                    </div>
                    <div class="text-xs text-gray-400 mt-1">all time</div>
                </div>
            </div>

            {{-- Filters --}}
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-4 border-b border-gray-200">
                    <form method="GET" action="{{ route('admin.rewards.index') }}" class="flex flex-wrap items-center gap-3">
                        <input type="text" name="search" value="{{ request('search') }}"
                               placeholder="Search user, email, order #..."
                               class="border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm text-sm flex-1 min-w-[200px]">

                        <select name="status" class="border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm text-sm">
                            <option value="">All statuses</option>
                            <option value="pending" @selected(request('status') === 'pending')>Pending</option>
                            <option value="completed" @selected(request('status') === 'completed')>Completed</option>
                        </select>

                        <select name="reward_type" class="border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm text-sm">
                            <option value="">All types</option>
                            @foreach ($rewardTypes as $type)
                                <option value="{{ $type }}" @selected(request('reward_type') === $type)>{{ ucfirst(str_replace('_', ' ', $type)) }}</option>
                            @endforeach
                        </select>

                        <button type="submit" class="inline-flex items-center px-4 py-2 bg-indigo-600 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition ease-in-out duration-150">
                            Filter
                        </button>

                        @if (request('search') || request('status') || request('reward_type'))
                            <a href="{{ route('admin.rewards.index') }}" class="text-sm text-gray-500 hover:text-gray-700 underline">
                                Clear filters
                            </a>
                        @endif
                    </form>
                </div>
