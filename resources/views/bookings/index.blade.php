@extends('layouts.app')

@section('content')
<div class="max-w-7xl mx-auto">

    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center mb-6 gap-4">
        <h1 class="text-2xl font-bold text-gray-900 dark:text-white">Bookings</h1>
        <div class="flex items-center gap-2">
            @if(auth()->user()->can('bookings.delete'))
            <a href="{{ route('bookings.trashed') }}"
                class="text-gray-700 bg-white hover:bg-gray-100 border border-gray-200 focus:ring-4 focus:ring-gray-200 font-medium rounded-lg text-sm px-5 py-2.5 dark:bg-gray-700 dark:text-gray-300 dark:border-gray-500 dark:hover:bg-gray-600">
                Deleted Bookings
            </a>
            @endif
            <a href="{{ route('bookings.create') }}"
                class="text-white bg-blue-700 hover:bg-blue-800 focus:ring-4 focus:ring-blue-300 font-medium rounded-lg text-sm px-5 py-2.5 dark:bg-blue-600 dark:hover:bg-blue-700">
                + New Booking
            </a>
        </div>
    </div>

    @if(session('success'))
    <div class="flex items-center p-4 mb-4 text-sm text-green-800 rounded-lg bg-green-50 dark:bg-gray-800 dark:text-green-400"
        role="alert">{{ session('success') }}</div>
    @endif

    @if(session('error'))
    <div class="flex items-center p-4 mb-4 text-sm text-red-800 rounded-lg bg-red-50 dark:bg-gray-800 dark:text-red-400"
        role="alert">{{ session('error') }}</div>
    @endif

    {{-- Search & Filters --}}
    <div class="bg-white dark:bg-gray-800 shadow-md rounded-lg p-4 mb-6">
        <form method="GET" action="{{ route('bookings.index') }}" class="flex flex-col sm:flex-row gap-3">
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Booking ID or Case Ref..."
                class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 p-2.5 flex-1 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
            <select name="status"
                class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 p-2.5 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                <option value="">All Status</option>
                <option value="tentative" {{ request('status')==='tentative' ? 'selected' : '' }}>Tentative</option>
                <option value="confirmed" {{ request('status')==='confirmed' ? 'selected' : '' }}>Confirmed</option>
                <option value="completed" {{ request('status')==='completed' ? 'selected' : '' }}>Completed</option>
                <option value="cancelled" {{ request('status')==='cancelled' ? 'selected' : '' }}>Cancelled</option>
            </select>
            <input type="date" name="date_from" value="{{ request('date_from') }}" placeholder="From"
                class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 p-2.5 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
            <input type="date" name="date_to" value="{{ request('date_to') }}" placeholder="To"
                class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 p-2.5 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
            <button type="submit"
                class="text-white bg-blue-700 hover:bg-blue-800 focus:ring-4 focus:ring-blue-300 font-medium rounded-lg text-sm px-5 py-2.5 dark:bg-blue-600 dark:hover:bg-blue-700">Search</button>
            <a href="{{ route('bookings.index') }}"
                class="text-gray-500 bg-white hover:bg-gray-100 focus:ring-4 focus:outline-none focus:ring-gray-200 rounded-lg border border-gray-200 text-sm font-medium px-5 py-2.5 hover:text-gray-900 dark:bg-gray-700 dark:text-gray-300 dark:border-gray-500 dark:hover:text-white dark:hover:bg-gray-600">Clear</a>
        </form>
    </div>

    {{-- Table --}}
    <div class="relative overflow-x-auto shadow-md rounded-lg">
        <table class="w-full text-sm text-left text-gray-500 dark:text-gray-400">
            <thead class="text-xs text-gray-700 uppercase bg-gray-50 dark:bg-gray-700 dark:text-gray-400">
                <tr>
                    <th class="px-4 py-3 hidden lg:table-cell">Created</th>
                    <th class="px-4 py-3">Booking ID</th>
                    <th class="px-4 py-3">Date</th>
                    <th class="px-4 py-3">Room</th>
                    <th class="px-4 py-3">Session</th>
                    <th class="px-4 py-3 hidden md:table-cell">Matter Between</th>
                    <th class="px-4 py-3 hidden lg:table-cell">Arbitrator(s)</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($bookings as $booking)
                <tr
                    class="bg-white border-b dark:bg-gray-800 dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-600">
                    <td class="px-4 py-3 hidden lg:table-cell text-xs">{{ $booking->created_at->format('d/m/y') }}</td>
                    <td class="px-4 py-3 font-medium text-gray-900 dark:text-white">{{ $booking->booking_id }}</td>
                    <td class="px-4 py-3">{{ \Carbon\Carbon::parse($booking->booking_date)->format('d/m/y') }}</td>
                    <td class="px-4 py-3">{{ $booking->room->room_code }}</td>
                    <td class="px-4 py-3">
                        <span
                            class="px-2 py-0.5 rounded text-xs font-medium
                        {{ $booking->session_type === 'full_day' ? 'bg-purple-100 text-purple-800 dark:bg-purple-900 dark:text-purple-300' : '' }}
                        {{ $booking->session_type === 'half_am' ? 'bg-blue-100 text-blue-800 dark:bg-blue-900 dark:text-blue-300' : '' }}
                        {{ $booking->session_type === 'half_pm' ? 'bg-indigo-100 text-indigo-800 dark:bg-indigo-900 dark:text-indigo-300' : '' }}
                        {{ $booking->session_type === 'overtime' ? 'bg-orange-100 text-orange-800 dark:bg-orange-900 dark:text-orange-300' : '' }}">
                            {{ match($booking->session_type) { 'full_day' => 'Full', 'half_am' => 'AM', 'half_pm' =>
                            'PM', 'overtime' => 'OT', default => $booking->session_type } }}
                        </span>
                    </td>
                    <td class="px-4 py-3 hidden md:table-cell text-xs">
                        @php
                        $claimant = $booking->participants->where('role', 'claimant')->first();
                        $respondent = $booking->participants->where('role', 'respondent')->first();
                        @endphp
                        {{ ($claimant?->contact?->name ?? 'TBA') . ' v ' . ($respondent?->contact?->name ?? 'TBA') }}
                    </td>
                    <td class="px-4 py-3 hidden lg:table-cell text-xs">
                        @php $arbitrators = $booking->participants->whereIn('role', ['presiding_arbitrator',
                        'co_arbitrator']); @endphp
                        @foreach($arbitrators as $arb)
                        {{ $arb->contact->name ?? '-' }}@if(!$loop->last), @endif
                        @endforeach
                    </td>
                    <td class="px-4 py-3">
                        <span
                            class="px-2 py-1 text-xs font-medium rounded
                        {{ $booking->booking_status === 'confirmed' ? 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-300' : '' }}
                        {{ $booking->booking_status === 'tentative' ? 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900 dark:text-yellow-300' : '' }}
                        {{ $booking->booking_status === 'cancelled' ? 'bg-red-100 text-red-800 dark:bg-red-900 dark:text-red-300' : '' }}
                        {{ $booking->booking_status === 'completed' ? 'bg-blue-100 text-blue-800 dark:bg-blue-900 dark:text-blue-300' : '' }}">
                            {{ ucfirst($booking->booking_status) }}
                        </span>
                    </td>
                    <td class="px-4 py-3">
                        <div class="inline-flex rounded-md shadow-sm" role="group">
                            <a href="{{ route('bookings.edit', $booking) }}?view=1"
                                class="px-3 py-1.5 text-xs font-medium text-blue-700 bg-blue-100 border border-blue-200 rounded-s-lg hover:bg-blue-200 dark:bg-blue-900 dark:text-blue-300 dark:border-blue-700 dark:hover:bg-blue-800 no-underline">View</a>
                            <a href="{{ route('bookings.edit', $booking) }}"
                                class="px-3 py-1.5 text-xs font-medium text-green-700 bg-green-100 border-t border-b border-green-200 hover:bg-green-200 dark:bg-green-900 dark:text-green-300 dark:border-green-700 dark:hover:bg-green-800 no-underline">Edit</a>
                            <form action="{{ route('bookings.cancel', $booking) }}" method="POST"
                                onsubmit="return confirm('Cancel this booking?');" class="flex">@csrf
                                <button
                                    class="px-3 py-1.5 text-xs font-medium text-yellow-700 bg-yellow-100 border-t border-b border-yellow-200 hover:bg-yellow-200 dark:bg-yellow-900 dark:text-yellow-300 dark:border-yellow-700 dark:hover:bg-yellow-800">Cancel</button>
                            </form>
                            <form action="{{ route('bookings.destroy', $booking) }}" method="POST"
                                onsubmit="return confirm('Delete this booking? It can be restored later.');" class="flex">@csrf
                                @method('DELETE') <button
                                    class="px-3 py-1.5 text-xs font-medium text-red-700 bg-red-100 border border-red-200 rounded-e-lg hover:bg-red-200 dark:bg-red-900 dark:text-red-300 dark:border-red-700 dark:hover:bg-red-800">Delete</button>
                            </form>
                        </div>
                    </td>
                </tr>
                @empty
                <tr class="bg-white dark:bg-gray-800">
                    <td colspan="9" class="px-4 py-8 text-center text-gray-500 dark:text-gray-400">No bookings found.
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- Pagination --}}
    <div class="mt-4">
        {{ $bookings->links() }}
    </div>
</div>
@endsection