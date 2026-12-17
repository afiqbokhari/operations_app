@extends('layouts.app')

@section('content')
<div class="max-w-7xl mx-auto">

    @if(session('success'))
        <div class="flex items-center p-4 mb-4 text-sm text-green-800 rounded-lg bg-green-50 dark:bg-gray-800 dark:text-green-400" role="alert">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="flex items-center p-4 mb-4 text-sm text-red-800 rounded-lg bg-red-50 dark:bg-gray-800 dark:text-red-400" role="alert">{{ session('error') }}</div>
    @endif

    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center mb-6 gap-4">
        <h1 class="text-2xl font-bold text-gray-900 dark:text-white">Courier</h1>
        @can('courier.create')
        <a href="{{ route('front-desk.courier.create') }}"
            class="text-white bg-blue-700 hover:bg-blue-800 focus:ring-4 focus:ring-blue-300 font-medium rounded-lg text-sm px-5 py-2.5 dark:bg-blue-600 dark:hover:bg-blue-700">
            + Log New Courier Item
        </a>
        @endcan
    </div>

    {{-- Summary Cards --}}
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
        <div class="bg-white dark:bg-gray-800 shadow-md rounded-lg p-5">
            <p class="text-sm text-gray-500 dark:text-gray-400">Today's Items</p>
            <p class="text-3xl font-bold text-blue-600 dark:text-blue-400">{{ $todayCount }}</p>
        </div>
        <div class="bg-white dark:bg-gray-800 shadow-md rounded-lg p-5">
            <p class="text-sm text-gray-500 dark:text-gray-400">Pending</p>
            <p class="text-3xl font-bold text-yellow-600 dark:text-yellow-400">{{ $pendingCount }}</p>
        </div>
        <div class="bg-white dark:bg-gray-800 shadow-md rounded-lg p-5">
            <p class="text-sm text-gray-500 dark:text-gray-400">In Transit</p>
            <p class="text-3xl font-bold text-purple-600 dark:text-purple-400">{{ $inTransitCount }}</p>
        </div>
        <div class="bg-white dark:bg-gray-800 shadow-md rounded-lg p-5">
            <p class="text-sm text-gray-500 dark:text-gray-400">Delivered</p>
            <p class="text-3xl font-bold text-green-600 dark:text-green-400">{{ $deliveredCount }}</p>
        </div>
    </div>

    {{-- Search & Filters --}}
    <div class="bg-white dark:bg-gray-800 shadow-md rounded-lg p-4 mb-6">
        <form method="GET" action="{{ route('front-desk.courier.index') }}" class="flex flex-col sm:flex-row sm:flex-wrap lg:flex-nowrap sm:items-center gap-2">
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Search..."
                @input.debounce.500ms="$el.form.requestSubmit()"
                @keydown.enter.prevent="$el.form.requestSubmit()"
                class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 p-2 flex-1 min-w-[160px] dark:bg-gray-700 dark:border-gray-600 dark:text-white">
            <select name="status" @change="$el.form.requestSubmit()"
                class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 p-2 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                <option value="">All Status</option>
                @foreach(\App\Models\Courier::STATUSES as $value => $label)
                    <option value="{{ $value }}" {{ request('status') === $value ? 'selected' : '' }}>{{ $label }}</option>
                @endforeach
            </select>
            <input type="date" name="date_from" value="{{ request('date_from') }}" @change="$el.form.requestSubmit()"
                class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 p-2 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
            <input type="date" name="date_to" value="{{ request('date_to') }}" @change="$el.form.requestSubmit()"
                class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 p-2 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
            <a href="{{ route('front-desk.courier.index', array_merge(request()->except(['page', 'date_from', 'date_to']), ['date_from' => now()->toDateString(), 'date_to' => now()->toDateString()])) }}"
                class="text-white bg-emerald-600 hover:bg-emerald-700 focus:ring-4 focus:outline-none focus:ring-emerald-300 rounded-lg text-sm font-medium px-3 py-2 whitespace-nowrap">Today</a>
            <a href="{{ route('front-desk.courier.index') }}"
                class="text-gray-500 bg-white hover:bg-gray-100 focus:ring-4 focus:outline-none focus:ring-gray-200 rounded-lg border border-gray-200 text-sm font-medium px-3 py-2 whitespace-nowrap hover:text-gray-900 dark:bg-gray-700 dark:text-gray-300 dark:border-gray-500 dark:hover:text-white dark:hover:bg-gray-600">Clear</a>
            <button type="submit"
                class="text-white bg-blue-700 hover:bg-blue-800 focus:ring-4 focus:ring-blue-300 font-medium rounded-lg text-sm px-3 py-2 whitespace-nowrap dark:bg-blue-600 dark:hover:bg-blue-700">Filter</button>
        </form>
    </div>

    {{-- Table --}}
    <div class="relative overflow-x-auto shadow-md rounded-lg">
        <table class="w-full text-sm text-left text-gray-500 dark:text-gray-400">
            <thead class="text-xs text-gray-700 uppercase bg-gray-50 dark:bg-gray-700 dark:text-gray-400">
                <tr>
                    <th class="px-3 py-3 hidden lg:table-cell">Date Handed</th>
                    <th class="px-3 py-3">Addressee</th>
                    <th class="px-3 py-3 hidden md:table-cell">Address</th>
                    <th class="px-3 py-3 hidden lg:table-cell">Courier</th>
                    <th class="px-3 py-3 hidden lg:table-cell">Tracking No</th>
                    <th class="px-3 py-3 hidden lg:table-cell">Handed By</th>
                    <th class="px-3 py-3">Status</th>
                    <th class="px-3 py-3 w-32">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($couriers as $courier)
                <tr class="bg-white border-b dark:bg-gray-800 dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-600">
                    <td class="px-3 py-3 hidden lg:table-cell text-xs whitespace-nowrap">{{ $courier->date_handed?->format('d/m/y') }}</td>
                    <td class="px-3 py-3 font-medium text-gray-900 dark:text-white whitespace-nowrap">{{ $courier->contact?->name ?? '-' }}</td>
                    <td class="px-3 py-3 hidden md:table-cell whitespace-nowrap">{{ $courier->address_to }}</td>
                    <td class="px-3 py-3 hidden lg:table-cell whitespace-nowrap">{{ $courier->courier_company ?? '-' }}</td>
                    <td class="px-3 py-3 hidden lg:table-cell whitespace-nowrap">{{ $courier->tracking_number ?? '-' }}</td>
                    <td class="px-3 py-3 hidden lg:table-cell whitespace-nowrap">{{ $courier->handedBy?->name ?? '-' }}</td>
                    <td class="px-3 py-3">
                        @php
                            $badge = [
                                'pending' => 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900 dark:text-yellow-300',
                                'processed' => 'bg-blue-100 text-blue-800 dark:bg-blue-900 dark:text-blue-300',
                                'dispatched' => 'bg-purple-100 text-purple-800 dark:bg-purple-900 dark:text-purple-300',
                                'delivered' => 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-300',
                            ][$courier->status] ?? 'bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-300';
                        @endphp
                        <span class="px-2 py-0.5 rounded text-xs font-medium {{ $badge }}">{{ $courier->status_label }}</span>
                    </td>
                    <td class="px-3 py-3">
                        <div class="flex items-center gap-1">
                            <a href="{{ route('front-desk.courier.show', $courier) }}" title="View"
                                class="p-1.5 text-blue-600 hover:bg-blue-100 rounded dark:text-blue-400 dark:hover:bg-blue-900">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                            </a>
                            @can('courier.edit')
                            <a href="{{ route('front-desk.courier.edit', $courier) }}" title="Edit"
                                class="p-1.5 text-green-600 hover:bg-green-100 rounded dark:text-green-400 dark:hover:bg-green-900">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                            </a>
                            @endcan
                            @can('courier.delete')
                            <form action="{{ route('front-desk.courier.destroy', $courier) }}" method="POST"
                                onsubmit="return confirm('Delete this item?');" class="inline">
                                @csrf @method('DELETE')
                                <button title="Delete" class="p-1.5 text-red-600 hover:bg-red-100 rounded dark:text-red-400 dark:hover:bg-red-900">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                </button>
                            </form>
                            @endcan
                        </div>
                    </td>
                </tr>
                @empty
                <tr class="bg-white dark:bg-gray-800">
                    <td colspan="8" class="px-4 py-8 text-center text-gray-500 dark:text-gray-400">No courier items found.</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- Pagination --}}
    <div class="mt-4">
        {{ $couriers->links() }}
    </div>
</div>
@endsection
