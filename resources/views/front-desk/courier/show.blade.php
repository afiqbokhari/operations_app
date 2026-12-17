@extends('layouts.app')

@section('content')
<div class="max-w-7xl mx-auto">

    @if(session('success'))
        <div class="flex items-center p-4 mb-4 text-sm text-green-800 rounded-lg bg-green-50 dark:bg-gray-800 dark:text-green-400" role="alert">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="flex items-center p-4 mb-4 text-sm text-red-800 rounded-lg bg-red-50 dark:bg-gray-800 dark:text-red-400" role="alert">{{ session('error') }}</div>
    @endif

    <div class="mb-6">
        <a href="{{ route('front-desk.courier.index') }}" class="text-blue-600 dark:text-blue-500 hover:underline">← Back to Courier Log</a>
    </div>

    @php
        $badge = [
            'pending' => 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900 dark:text-yellow-300',
            'processed' => 'bg-blue-100 text-blue-800 dark:bg-blue-900 dark:text-blue-300',
            'dispatched' => 'bg-purple-100 text-purple-800 dark:bg-purple-900 dark:text-purple-300',
            'delivered' => 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-300',
        ][$courier->status] ?? 'bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-300';
    @endphp

    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center mb-6 gap-4">
        <h1 class="text-2xl font-bold text-gray-900 dark:text-white">Courier Item Details</h1>
        <div class="flex gap-2 flex-wrap">
            @can('courier.edit')
            <a href="{{ route('front-desk.courier.edit', $courier) }}"
                class="text-white bg-blue-700 hover:bg-blue-800 focus:ring-4 focus:ring-blue-300 font-medium rounded-lg text-sm px-5 py-2.5 dark:bg-blue-600 dark:hover:bg-blue-700 no-underline">
                Edit Item
            </a>
            @endcan
            @can('courier.delete')
            <form action="{{ route('front-desk.courier.destroy', $courier) }}" method="POST"
                onsubmit="return confirm('Delete this item?');" class="inline">
                @csrf @method('DELETE')
                <button type="submit"
                    class="text-white bg-red-700 hover:bg-red-800 focus:ring-4 focus:ring-red-300 font-medium rounded-lg text-sm px-5 py-2.5 dark:bg-red-600 dark:hover:bg-red-700">
                    Delete
                </button>
            </form>
            @endcan
        </div>
    </div>

    {{-- Status banner --}}
    <div class="bg-white dark:bg-gray-800 shadow-md rounded-lg p-5 mb-6 flex flex-col sm:flex-row justify-between items-start sm:items-center gap-3">
        <div class="flex items-center gap-3">
            <span class="px-3 py-1 text-sm font-medium rounded {{ $badge }}">{{ $courier->status_label }}</span>
            @if($courier->reference_number)
                <span class="px-3 py-1 text-sm font-medium rounded bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-300">Ref: {{ $courier->reference_number }}</span>
            @endif
        </div>
        <div class="text-sm text-gray-600 dark:text-gray-400">
            Logged {{ $courier->created_at?->format('d/m/y H:i') }} by {{ $courier->loggedBy?->name ?? 'Unknown' }}
        </div>
    </div>

    @can('courier.edit')
    {{-- Status update --}}
    <div class="bg-white dark:bg-gray-800 shadow-md rounded-lg p-5 mb-6">
        <h2 class="text-sm font-semibold text-gray-700 dark:text-gray-300 mb-3">Update Tracking Status</h2>
        <form action="{{ route('front-desk.courier.update-status', $courier) }}" method="POST" class="flex flex-col sm:flex-row gap-2 sm:items-center">
            @csrf
            @method('PATCH')
            <select name="status" required
                class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 p-2 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                @foreach(\App\Models\Courier::STATUSES as $value => $label)
                    <option value="{{ $value }}" {{ $courier->status === $value ? 'selected' : '' }}>{{ $label }}</option>
                @endforeach
            </select>
            <button type="submit"
                class="text-white bg-blue-700 hover:bg-blue-800 font-medium rounded-lg text-sm px-4 py-2">
                Update Status
            </button>
        </form>
    </div>
    @endcan

    {{-- Main info --}}
    <div class="bg-white dark:bg-gray-800 shadow-md rounded-lg p-6 mb-6">
        <h2 class="text-lg font-semibold text-gray-900 dark:text-white mb-4">Courier Information</h2>
        <div class="grid gap-6 md:grid-cols-2">
            <div>
                <p class="text-sm text-gray-500 dark:text-gray-400">Date Handed</p>
                <p class="font-medium text-gray-900 dark:text-white">{{ $courier->date_handed?->format('d/m/Y') ?? '-' }}</p>
            </div>
            <div>
                <p class="text-sm text-gray-500 dark:text-gray-400">Reference Number</p>
                <p class="font-medium text-gray-900 dark:text-white">{{ $courier->reference_number ?? '-' }}</p>
            </div>
            <div>
                <p class="text-sm text-gray-500 dark:text-gray-400">Addressee / Contact</p>
                <p class="font-medium text-gray-900 dark:text-white">{{ $courier->contact?->name ?? '-' }}</p>
            </div>
            <div>
                <p class="text-sm text-gray-500 dark:text-gray-400">Address To</p>
                <p class="font-medium text-gray-900 dark:text-white">{{ $courier->address_to }}</p>
            </div>
            <div>
                <p class="text-sm text-gray-500 dark:text-gray-400">Courier Company</p>
                <p class="font-medium text-gray-900 dark:text-white">{{ $courier->courier_company ?? '-' }}</p>
            </div>
            <div>
                <p class="text-sm text-gray-500 dark:text-gray-400">Tracking Number</p>
                <p class="font-medium text-gray-900 dark:text-white">{{ $courier->tracking_number ?? '-' }}</p>
            </div>
            <div>
                <p class="text-sm text-gray-500 dark:text-gray-400">Handed By</p>
                <p class="font-medium text-gray-900 dark:text-white">{{ $courier->handedBy?->name ?? '-' }}</p>
            </div>
            <div>
                <p class="text-sm text-gray-500 dark:text-gray-400">Matter / Case Reference</p>
                <p class="font-medium text-gray-900 dark:text-white">{{ $courier->matter?->name ?? '-' }}</p>
            </div>
            <div>
                <p class="text-sm text-gray-500 dark:text-gray-400">Case Reference</p>
                <p class="font-medium text-gray-900 dark:text-white">{{ $courier->case_reference ?? '-' }}</p>
            </div>
        </div>

        <div class="mt-6">
            <p class="text-sm text-gray-500 dark:text-gray-400 mb-2">Document Type(s)</p>
            <div class="flex flex-wrap gap-1">
                @forelse($courier->doc_type ?? [] as $doc)
                    <span class="bg-blue-100 text-blue-800 text-xs font-medium px-2 py-0.5 rounded dark:bg-blue-900 dark:text-blue-300">{{ $doc }}</span>
                @empty
                    <span class="text-sm text-gray-400">-</span>
                @endforelse
            </div>
        </div>

        @if($courier->details)
        <div class="mt-6">
            <p class="text-sm text-gray-500 dark:text-gray-400 mb-1">Details</p>
            <p class="text-gray-900 dark:text-white whitespace-pre-line">{{ $courier->details }}</p>
        </div>
        @endif

        @if($courier->remarks)
        <div class="mt-6">
            <p class="text-sm text-gray-500 dark:text-gray-400 mb-1">Remarks</p>
            <p class="text-gray-900 dark:text-white whitespace-pre-line">{{ $courier->remarks }}</p>
        </div>
        @endif
    </div>

    {{-- Tracking info --}}
    <div class="bg-white dark:bg-gray-800 shadow-md rounded-lg p-6">
        <h2 class="text-lg font-semibold text-gray-900 dark:text-white mb-4">Tracking Information</h2>
        <div class="grid gap-6 md:grid-cols-3">
            <div>
                <p class="text-sm text-gray-500 dark:text-gray-400">Processed By</p>
                <p class="font-medium text-gray-900 dark:text-white">{{ $courier->processedBy?->name ?? '-' }}</p>
            </div>
            <div>
                <p class="text-sm text-gray-500 dark:text-gray-400">Dispatched At</p>
                <p class="font-medium text-gray-900 dark:text-white">{{ $courier->dispatched_at?->format('d/m/Y H:i') ?? '-' }}</p>
            </div>
            <div>
                <p class="text-sm text-gray-500 dark:text-gray-400">Delivered At</p>
                <p class="font-medium text-gray-900 dark:text-white">{{ $courier->delivered_at?->format('d/m/Y H:i') ?? '-' }}</p>
            </div>
        </div>
    </div>
</div>
@endsection
