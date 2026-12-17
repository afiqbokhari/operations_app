@extends('layouts.app')

@section('content')
<div class="max-w-7xl mx-auto">

    @include('schedule.partials.header', ['inputType' => 'date'])

    <div class="mb-4">
        <span class="text-lg font-semibold text-gray-700 dark:text-gray-300">
            {{ \Carbon\Carbon::parse($date)->format('l, d F Y') }}
        </span>
    </div>

    {{-- Bookings --}}
    <h2 class="text-lg font-semibold text-gray-700 dark:text-gray-300 mb-3">Hearings</h2>
    @if($bookings->isEmpty())
    <div class="bg-white dark:bg-gray-800 shadow-md rounded-lg p-8 text-center text-gray-500 dark:text-gray-400">
        No bookings for this date.
    </div>
    @else
    <div class="relative overflow-x-auto shadow-md rounded-lg">
        <table class="w-full text-sm text-left text-gray-500 dark:text-gray-400">
            <thead class="text-xs text-gray-700 uppercase bg-gray-50 dark:bg-gray-700 dark:text-gray-400">
                <tr>
                    <th class="px-4 py-3">Room</th>
                    <th class="px-4 py-3">Session</th>
                    <th class="px-4 py-3">Case</th>
                    <th class="px-4 py-3 hidden md:table-cell">Claimant</th>
                    <th class="px-4 py-3 hidden md:table-cell">Respondent</th>
                    <th class="px-4 py-3 hidden lg:table-cell">Arbitrator(s)</th>
                    <th class="px-4 py-3 hidden lg:table-cell">Breakout Room(s)</th>
                    <th class="px-4 py-3 hidden lg:table-cell">Features</th>
                </tr>
            </thead>
            <tbody>
                @foreach($bookings as $booking)
                <tr class="bg-white border-b dark:bg-gray-800 dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-600 cursor-pointer h-28"
                    onclick="window.location='{{ route('bookings.edit', $booking) }}'">
                    <td class="px-4 py-3 font-medium text-gray-900 dark:text-white">{{ $booking->room->room_code }}</td>
                    <td class="px-4 py-3">
                        <span
                            class="px-2 py-0.5 rounded text-xs font-medium
                                {{ $booking->session_type === 'full_day' ? 'bg-purple-100 text-purple-800 dark:bg-purple-900 dark:text-purple-300' : '' }}
                                {{ $booking->session_type === 'half_am' ? 'bg-blue-100 text-blue-800 dark:bg-blue-900 dark:text-blue-300' : '' }}
                                {{ $booking->session_type === 'half_pm' ? 'bg-indigo-100 text-indigo-800 dark:bg-indigo-900 dark:text-indigo-300' : '' }}
                                {{ $booking->session_type === 'overtime' ? 'bg-orange-100 text-orange-800 dark:bg-orange-900 dark:text-orange-300' : '' }}">
                            {{ match($booking->session_type) { 'full_day' => 'Full Day', 'half_am' => 'AM', 'half_pm' =>
                            'PM', 'overtime' => 'OT', default => $booking->session_type } }}
                        </span>
                        <span class="text-xs text-gray-500 dark:text-gray-400 ml-1">
                            {{ \Carbon\Carbon::parse($booking->start_time)->format('H:i') }}-{{
                            \Carbon\Carbon::parse($booking->end_time)->format('H:i') }}
                        </span>
                    </td>
                    <td class="px-4 py-3">{{ $booking->case->reference_number ?? $booking->booking_id }}</td>
                    <td class="px-4 py-3 hidden md:table-cell">
                        @php $claimant = $booking->participants->where('role', 'claimant')->first(); @endphp
                        {{ $claimant?->contact?->name ?? '-' }}
                    </td>
                    <td class="px-4 py-3 hidden md:table-cell">
                        @php $respondent = $booking->participants->where('role', 'respondent')->first(); @endphp
                        {{ $respondent?->contact?->name ?? '-' }}
                    </td>
                    <td class="px-4 py-3 hidden lg:table-cell">
                        @php $arbitrators = $booking->participants->whereIn('role', ['presiding_arbitrator',
                        'co_arbitrator']); @endphp
                        @foreach($arbitrators as $arb)
                        {{ $arb->contact->name ?? '-' }}@if(!$loop->last), @endif
                        @endforeach
                    </td>
                    <td class="px-4 py-3 hidden lg:table-cell">
                        <div class="flex flex-wrap gap-1">
                            @forelse($booking->breakoutRooms as $breakout)
                            <span
                                class="bg-amber-100 text-amber-800 text-xs font-medium px-2 py-0.5 rounded dark:bg-amber-900 dark:text-amber-300">{{
                                $breakout->room?->room_code ?? '-' }}</span>
                            @empty
                            <span class="text-gray-300 dark:text-gray-600">-</span>
                            @endforelse
                        </div>
                    </td>
                    <td class="px-4 py-3 hidden lg:table-cell">
                        <div class="flex flex-wrap gap-1">
                            @foreach($booking->features as $feature)
                            <span
                                class="bg-blue-100 text-blue-800 text-xs font-medium px-2 py-0.5 rounded dark:bg-blue-900 dark:text-blue-300">{{
                                $feature->name }}</span>
                            @endforeach
                        </div>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @endif

    {{-- Approved Events --}}
    @if(isset($events) && $events->isNotEmpty())
    <div class="mt-6">
        <h2 class="text-lg font-semibold text-gray-700 dark:text-gray-300 mb-3">Meetings/Events</h2>
        <div class="relative overflow-x-auto shadow-md rounded-lg">
            <table class="w-full table-fixed text-sm text-left text-gray-500 dark:text-gray-400">
                <thead class="text-xs text-gray-700 uppercase bg-gray-50 dark:bg-gray-700 dark:text-gray-400">
                    <tr>
                        <th class="px-4 py-3 w-[10%]">Room</th>
                        <th class="px-4 py-3 w-[28%]">Event</th>
                        <th class="px-4 py-3 w-[12%]">Time</th>
                        <th class="px-4 py-3 w-[15%]">Breakout Room(s)</th>
                        <th class="px-4 py-3 w-[18%] hidden md:table-cell">Organizer</th>
                        <th class="px-4 py-3 w-[17%] hidden md:table-cell">Attendees</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($events as $event)
                    <tr class="bg-white border-b dark:bg-gray-800 dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-600 cursor-pointer h-28"
                        onclick="window.location='{{ route('events.edit', $event) }}'">
                        <td class="px-4 py-3 font-medium text-gray-900 dark:text-white truncate">{{
                            $event->room->room_code }}</td>
                        <td class="px-4 py-3 truncate">{{ $event->event_name }}</td>
                        <td class="px-4 py-3 text-xs">{{ $event->start_time }} - {{ $event->end_time }}</td>
                        <td class="px-4 py-3">
                            <div class="flex flex-wrap gap-1">
                                @forelse($event->breakoutRooms as $breakout)
                                <span
                                    class="bg-amber-100 text-amber-800 text-xs font-medium px-2 py-0.5 rounded dark:bg-amber-900 dark:text-amber-300">{{
                                    $breakout->room?->room_code ?? '-' }}</span>
                                @empty
                                <span class="text-gray-300 dark:text-gray-600">-</span>
                                @endforelse
                            </div>
                        </td>
                        <td class="px-4 py-3 hidden md:table-cell truncate">{{ $event->organizer ?? '-' }}</td>
                        <td class="px-4 py-3 hidden md:table-cell">{{ $event->attendees_count ?? '-' }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    @endif
</div>
@endsection