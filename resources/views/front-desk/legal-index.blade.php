@extends('layouts.app')

@section('content')
@php
    $currentTimeBatch = \App\Models\FrontDeskItem::getCurrentBatchNumber();
    $defaultPrintBatch = request('batch_number') ?: $currentTimeBatch;
    $defaultPrintBatch = $defaultPrintBatch !== null ? (string) $defaultPrintBatch : '';

    $todayParams = request()->except(['page', 'date', 'batch_number']);
    $todayParams['date'] = now()->toDateString();
    if ($currentTimeBatch !== null) {
        $todayParams['batch_number'] = $currentTimeBatch;
    }
@endphp
<div class="max-w-7xl mx-auto" x-data="{
    allSelected: false,
    selectedItems: [],
    selectedCount: 0,
    printOpen: false,
    printDate: {{ Js::from(request('date', '')) }},
    printBatch: {{ Js::from($defaultPrintBatch) }},
    openPrint() {
        const params = new URLSearchParams({{ Js::from((object) request()->except(['page', 'date', 'batch_number'])) }});
        if (this.printDate) params.set('date', this.printDate);
        if (this.printBatch) params.set('batch_number', this.printBatch);
        const url = '{{ route('front-desk.mail.legal.print') }}' + (params.toString() ? '?' + params.toString() : '');
        window.open(url, '_blank');
    }
}">

    @if(session('success'))
        <div class="flex items-center p-4 mb-4 text-sm text-green-800 rounded-lg bg-green-50 dark:bg-gray-800 dark:text-green-400" role="alert">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="flex items-center p-4 mb-4 text-sm text-red-800 rounded-lg bg-red-50 dark:bg-gray-800 dark:text-red-400" role="alert">{{ session('error') }}</div>
    @endif

    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center mb-6 gap-4">
        <h1 class="text-2xl font-bold text-gray-900 dark:text-white">Legal Mail / Packages</h1>
    </div>

    {{-- Search & Filters --}}
    <div class="bg-white dark:bg-gray-800 shadow-md rounded-lg p-4 mb-6">
        <form method="GET" action="{{ route('front-desk.mail.legal.index') }}" class="flex flex-col sm:flex-row sm:flex-wrap lg:flex-nowrap sm:items-center gap-2">
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Search..."
                @input.debounce.500ms="$el.form.requestSubmit()"
                @keydown.enter.prevent="$el.form.requestSubmit()"
                class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 p-2 flex-1 min-w-[160px] dark:bg-gray-700 dark:border-gray-600 dark:text-white">
            <select name="batch_number" @change="$el.form.requestSubmit()"
                class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 p-2 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                <option value="">All Batches</option>
                @foreach(range(1, 5) as $num)
                    <option value="{{ $num }}" {{ request('batch_number') == $num ? 'selected' : '' }}>Batch {{ $num }}</option>
                @endforeach
            </select>
            {{-- <select name="status"
                class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 p-2 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                <option value="">All</option>
                <option value="passed" {{ request('status')==='passed' ? 'selected' : '' }}>Pending Collection</option>
                <option value="collected" {{ request('status')==='collected' ? 'selected' : '' }}>Collected</option>
            </select> --}}
            <input type="date" name="date" value="{{ request('date') }}" @change="$el.form.requestSubmit()"
                class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 p-2 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
            <a href="{{ route('front-desk.mail.legal.index', $todayParams) }}"
                class="text-white bg-emerald-600 hover:bg-emerald-700 focus:ring-4 focus:outline-none focus:ring-emerald-300 rounded-lg text-sm font-medium px-3 py-2 whitespace-nowrap">Today</a>
            <a href="{{ route('front-desk.mail.legal.index') }}?date="
                class="text-gray-500 bg-white hover:bg-gray-100 focus:ring-4 focus:outline-none focus:ring-gray-200 rounded-lg border border-gray-200 text-sm font-medium px-3 py-2 whitespace-nowrap hover:text-gray-900 dark:bg-gray-700 dark:text-gray-300 dark:border-gray-500 dark:hover:text-white dark:hover:bg-gray-600">Clear</a>
            <button type="button"
                @click="printDate = {{ Js::from(request('date', '')) }}; printBatch = {{ Js::from($defaultPrintBatch) }}; printOpen = true"
                class="text-white bg-gray-700 hover:bg-gray-800 focus:ring-4 focus:outline-none focus:ring-gray-300 rounded-lg text-sm font-medium px-3 py-2 whitespace-nowrap dark:bg-gray-600 dark:hover:bg-gray-700">🖨️ Print</button>
        </form>
    </div>

    {{-- Batch Collect Button --}}
    <div class="mb-4" x-show="selectedCount > 0" x-cloak>
        <form action="{{ route('front-desk.mail.legal.batch-collect') }}" method="POST"
            onsubmit="return confirm('Mark selected item(s) as collected?');"
            class="inline-flex items-center gap-2">
            @csrf
            <template x-for="id in selectedItems" :key="id">
                <input type="hidden" name="items[]" :value="id">
            </template>
            <span class="text-sm text-gray-600 dark:text-gray-400" x-text="selectedCount + ' item(s) selected'"></span>
            <button type="submit"
                class="text-white bg-green-700 hover:bg-green-800 focus:ring-4 focus:ring-green-300 font-medium rounded-lg text-sm px-4 py-2 dark:bg-green-600 dark:hover:bg-green-700">
                ✓ Batch Collect
            </button>
        </form>
    </div>

    {{-- Table --}}
    <div class="relative overflow-x-auto shadow-md rounded-lg">
        <table class="w-full text-sm text-left text-gray-500 dark:text-gray-400">
            <thead class="text-xs text-gray-700 uppercase bg-gray-50 dark:bg-gray-700 dark:text-gray-400">
                <tr>
                    <th class="px-3 py-3 w-10">
                        <input type="checkbox" x-model="allSelected"
                            @change="if(allSelected) { selectedItems = {{ $items->pluck('id') }}; selectedCount = selectedItems.length; } else { selectedItems = []; selectedCount = 0; }"
                            class="w-4 h-4 text-blue-600 bg-gray-100 rounded border-gray-300 focus:ring-blue-500 dark:bg-gray-700 dark:border-gray-600">
                    </th>
                    <th class="px-3 py-3">Date</th>
                    <th class="px-3 py-3">From</th>
                    <th class="px-3 py-3">To</th>
                    <th class="px-3 py-3 hidden md:table-cell">Doc Type</th>
                    <th class="px-3 py-3 hidden lg:table-cell">Matter</th>
                    <th class="px-3 py-3">Status</th>
                    <th class="px-3 py-3 w-10">Action</th>
                </tr>
            </thead>
            <tbody>
                @forelse($items as $item)
                <tr class="bg-white border-b dark:bg-gray-800 dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-600">
                    <td class="px-3 py-3">
                        @if(!$item->collected_by)
                        <input type="checkbox" value="{{ $item->id }}"
                            x-model="selectedItems"
                            @change="selectedCount = selectedItems.length; allSelected = selectedCount === {{ $items->total() }}"
                            class="w-4 h-4 text-blue-600 bg-gray-100 rounded border-gray-300 focus:ring-blue-500 dark:bg-gray-700 dark:border-gray-600">
                        @endif
                    </td>
                    <td class="px-3 py-3 text-xs whitespace-nowrap">{{ $item->date_received->format('d/m/y') }}</td>
                    <td class="px-3 py-3 font-medium text-gray-900 dark:text-white whitespace-nowrap">{{ $item->contact?->name ?? '-' }}</td>
                    <td class="px-3 py-3 whitespace-nowrap">{{ $item->address_to }}</td>
                    <td class="px-3 py-3 hidden md:table-cell">
                        <div class="flex flex-wrap gap-1">
                            @foreach($item->doc_type as $doc)
                                <span class="bg-blue-100 text-blue-800 text-xs font-medium px-2 py-0.5 rounded dark:bg-blue-900 dark:text-blue-300">{{ $doc }}</span>
                            @endforeach
                        </div>
                    </td>
                    <td class="px-3 py-3 hidden lg:table-cell text-xs">{{ $item->matter?->name ?? '-' }}</td>
                    <td class="px-3 py-3">
                        @if($item->collected_by)
                            <span class="inline-flex items-center gap-1">
                                <span class="w-2 h-2 rounded-full bg-green-500"></span>
                                <span class="text-xs text-green-700 dark:text-green-400">
                                    Collected by {{ $item->collectedBy?->name ?? '-' }}
                                    @if($item->collected_at)
                                        <span class="text-gray-500 dark:text-gray-400">· {{ $item->collected_at->format('d/m/y H:i') }}</span>
                                    @endif
                                </span>
                            </span>
                        @else
                            <span class="inline-flex items-center gap-1">
                                <span class="w-2 h-2 rounded-full bg-yellow-500"></span>
                                <span class="text-xs text-yellow-700 dark:text-yellow-400">
                                    Pending Collection
                                    @if($item->passedBy)
                                        <span class="text-gray-500 dark:text-gray-400">by {{ $item->passedBy->name }}@if($item->passed_at) · {{ $item->passed_at->format('d/m/y H:i') }}@endif</span>
                                    @endif
                                </span>
                            </span>
                        @endif
                    </td>
                    <td class="px-3 py-3">
                        @if(!$item->collected_by)
                        <form action="{{ route('front-desk.mail.legal.collect', $item) }}" method="POST"
                            onsubmit="return confirm('Mark as collected?');" class="inline">
                            @csrf
                            <button title="Collect" class="p-1.5 text-green-600 hover:bg-green-100 rounded dark:text-green-400 dark:hover:bg-green-900">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                            </button>
                        </form>
                        @else
                            <span class="text-xs text-gray-400">-</span>
                        @endif
                    </td>
                </tr>
                @empty
                <tr class="bg-white dark:bg-gray-800">
                    <td colspan="8" class="px-4 py-8 text-center text-gray-500 dark:text-gray-400">No items passed to legal yet.</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">
        {{ $items->links() }}
    </div>

    {{-- Print Modal --}}
    <div x-show="printOpen" x-cloak @keydown.escape.window="printOpen = false" class="fixed inset-0 z-[60] flex items-center justify-center">
        <div class="fixed inset-0 bg-black/50" @click="printOpen = false"></div>
        <div class="relative bg-white dark:bg-gray-800 rounded-lg shadow-xl w-full max-w-md mx-4 p-5 z-10">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-lg font-semibold text-gray-900 dark:text-white">Print Legal Mail / Packages</h3>
                <button type="button" @click="printOpen = false"
                    class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-300 text-xl leading-none">✕</button>
            </div>
            <p class="text-sm text-gray-500 dark:text-gray-400 mb-4">Choose the date and batch to print. Defaults to the current filter, or the current batch by time when none is selected.</p>
            <div class="grid grid-cols-2 gap-3 mb-4">
                <div>
                    <label class="block mb-1 text-sm font-medium text-gray-900 dark:text-white">Date</label>
                    <input type="date" x-model="printDate"
                        class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 p-2.5 w-full dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                </div>
                <div>
                    <label class="block mb-1 text-sm font-medium text-gray-900 dark:text-white">Batch</label>
                    <select x-model="printBatch"
                        class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 p-2.5 w-full dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                        <option value="">All Batches</option>
                        @foreach(range(1, 5) as $num)
                            <option value="{{ $num }}">Batch {{ $num }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="flex justify-end gap-2">
                <button type="button" @click="printOpen = false"
                    class="text-gray-500 bg-white hover:bg-gray-100 rounded-lg border border-gray-200 text-sm font-medium px-4 py-2 dark:bg-gray-700 dark:text-gray-300 dark:border-gray-500">Cancel</button>
                <button type="button" @click="printOpen = false; openPrint()"
                    class="text-white bg-blue-700 hover:bg-blue-800 focus:ring-4 focus:ring-blue-300 font-medium rounded-lg text-sm px-4 py-2 dark:bg-blue-600 dark:hover:bg-blue-700">🖨️ Print</button>
            </div>
        </div>
    </div>
</div>
@endsection