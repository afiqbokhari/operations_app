<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\BookingBreakoutRoom;
use App\Models\Event;
use App\Models\Room;
use Illuminate\Http\Request;
use Carbon\Carbon;

class EventController extends Controller
{
    /**
     * Maximum number of days (inclusive) an event may span.
     */
    private const MAX_RANGE_DAYS = 30;

    public function index(Request $request)
    {
        $events = Event::with(['room', 'bookedBy', 'reviewedBy'])
            ->when($request->status, fn($q, $s) => $q->where('status', $s))
            ->when($request->search, fn($q, $s) => $q->where('event_name', 'like', "%{$s}%"))
            ->when($request->date_from, fn($q, $d) => $q->where('start_date', '>=', $d))
            ->when($request->date_to, fn($q, $d) => $q->where('start_date', '<=', $d))
            ->orderBy('created_at', 'desc')
            ->paginate(20);

        return view('events.index', compact('events'));
    }

    public function create(Request $request)
    {
        $rooms = Room::where('status', 'active')->orderedByType()->get();

        [$startDate, $endDate, $startTime, $endTime] = $this->resolveAvailabilityWindow($request);

        // Per-room availability for the requested date range and time window
        $roomAvailability = $this->buildRoomAvailability(
            $rooms->pluck('id')->all(),
            $startDate,
            $endDate,
            $startTime,
            $endTime
        );

        $rangeLabel = $startDate === $endDate
            ? Carbon::parse($startDate)->format('d/m/Y')
            : Carbon::parse($startDate)->format('d/m/Y') . ' – ' . Carbon::parse($endDate)->format('d/m/Y');

        $selectedRoomId = $request->get('room_id');

        return view('events.create', compact(
            'rooms', 'roomAvailability', 'startDate', 'endDate', 'startTime', 'endTime', 'rangeLabel', 'selectedRoomId'
        ));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'event_name' => 'required|string|max:255',
            'room_id' => 'required|exists:rooms,id',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'start_time' => 'required',
            'end_time' => 'required|after:start_time',
            'organizer' => 'nullable|string|max:255',
            'attendees_count' => 'nullable|integer|min:1',
            'setup_needed' => 'boolean',
            'catering_needed' => 'boolean',
            'notes' => 'nullable|string',
        ]);

        $conflictDates = $this->roomConflictDates(
            [$validated['room_id']],
            $validated['start_date'],
            $validated['end_date'],
            $validated['start_time'],
            $validated['end_time']
        );

        if (!empty($conflictDates)) {
            $blocked = array_map(
                fn ($date) => Carbon::parse($date)->format('d/m/Y'),
                $conflictDates[(int) $validated['room_id']] ?? []
            );

            return back()->withInput()->with('error', 'Room is already booked on: ' . implode(', ', $blocked) . '.');
        }

        Event::create([
            'event_name' => $validated['event_name'],
            'room_id' => $validated['room_id'],
            'start_date' => $validated['start_date'],
            'end_date' => $validated['end_date'],
            'start_time' => $validated['start_time'],
            'end_time' => $validated['end_time'],
            'organizer' => $validated['organizer'] ?? null,
            'attendees_count' => $validated['attendees_count'] ?? null,
            'setup_needed' => $validated['setup_needed'] ?? false,
            'catering_needed' => $validated['catering_needed'] ?? false,
            'notes' => $validated['notes'] ?? null,
            'status' => 'pending',
            'booked_by' => auth()->id(),
        ]);

        return redirect()->route('events.index')->with('success', 'Event request submitted for approval.');
    }

    public function approve(Event $event)
    {
        $event->update([
            'status' => 'approved',
            'reviewed_by' => auth()->id(),
            'reviewed_at' => now(),
        ]);

        return back()->with('success', 'Event approved.');
    }

    public function reject(Request $request, Event $event)
    {
        $event->update([
            'status' => 'rejected',
            'reviewed_by' => auth()->id(),
            'reviewed_at' => now(),
            'reject_reason' => $request->reason,
        ]);

        return back()->with('success', 'Event rejected.');
    }

    public function edit(Event $event)
    {
        $event->load(['features', 'breakoutRooms.room']);
        $rooms = Room::where('status', 'active')->orderedByType()->get();
        return view('events.edit', compact('event', 'rooms'));
    }

    public function update(Request $request, Event $event)
    {
        $validated = $request->validate([
            'event_name' => 'required|string|max:255',
            'room_id' => 'required|exists:rooms,id',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'start_time' => 'required',
            'end_time' => 'required|after:start_time',
            'organizer' => 'nullable|string|max:255',
            'attendees_count' => 'nullable|integer|min:1',
            'setup_needed' => 'boolean',
            'catering_needed' => 'boolean',
            'notes' => 'nullable|string',
        ]);

        $conflictDates = $this->roomConflictDates(
            [$validated['room_id']],
            $validated['start_date'],
            $validated['end_date'],
            $validated['start_time'],
            $validated['end_time'],
            $event->id
        );

        if (!empty($conflictDates)) {
            $blocked = array_map(
                fn ($date) => Carbon::parse($date)->format('d/m/Y'),
                $conflictDates[(int) $validated['room_id']] ?? []
            );

            return back()->withInput()->with('error', 'Room is already booked on: ' . implode(', ', $blocked) . '.');
        }

        $event->update([
            'event_name' => $validated['event_name'],
            'room_id' => $validated['room_id'],
            'start_date' => $validated['start_date'],
            'end_date' => $validated['end_date'],
            'start_time' => $validated['start_time'],
            'end_time' => $validated['end_time'],
            'organizer' => $validated['organizer'] ?? null,
            'attendees_count' => $validated['attendees_count'] ?? null,
            'setup_needed' => $validated['setup_needed'] ?? false,
            'catering_needed' => $validated['catering_needed'] ?? false,
            'notes' => $validated['notes'] ?? null,
        ]);

        return redirect()->route('events.index')->with('success', 'Event updated.');
    }

    public function cancel(Event $event)
    {
        $event->update(['status' => 'rejected', 'reject_reason' => 'Cancelled by user']);
        return redirect()->route('events.index')->with('success', 'Event cancelled.');
    }

    /**
     * Resolve and normalise the GET parameters used to preview room availability.
     *
     * @return array{0: string, 1: string, 2: string, 3: string} [startDate, endDate, startTime, endTime]
     */
    private function resolveAvailabilityWindow(Request $request): array
    {
        $fallbackDate = Carbon::today()->toDateString();

        try {
            $start = Carbon::parse($request->get('start_date', $fallbackDate))->startOfDay();
        } catch (\Exception $e) {
            $start = Carbon::today();
        }

        try {
            $end = Carbon::parse($request->get('end_date', $start->toDateString()))->startOfDay();
        } catch (\Exception $e) {
            $end = $start->copy();
        }

        if ($end->lt($start)) {
            $end = $start->copy();
        }

        if ($start->diffInDays($end) > self::MAX_RANGE_DAYS) {
            $end = $start->copy()->addDays(self::MAX_RANGE_DAYS);
        }

        $startTime = $this->normalizeTime($request->get('start_time'), '09:00:00');
        $endTime = $this->normalizeTime($request->get('end_time'), '17:00:00');

        if ($endTime <= $startTime) {
            $endTime = $startTime === '23:59:59' ? $startTime : Carbon::parse($startTime)->addHour()->format('H:i:s');
        }

        return [$start->toDateString(), $end->toDateString(), $startTime, $endTime];
    }

    /**
     * Normalise a submitted time to H:i:s, falling back to a default when empty/invalid.
     */
    private function normalizeTime(?string $time, string $default): string
    {
        $time = trim((string) $time);

        if ($time === '') {
            return $default;
        }

        try {
            return Carbon::parse($time)->format('H:i:s');
        } catch (\Exception $e) {
            return $default;
        }
    }

    /**
     * Build a per-room availability map for the requested date range and time window.
     *
     * A room is available only when it is free on EVERY date in the range.
     *
     * @param  array<int, int>  $roomIds
     * @return array<int, array{available: bool, blocked_dates: array<int, string>}>
     */
    private function buildRoomAvailability(array $roomIds, string $startDate, string $endDate, string $startTime, string $endTime): array
    {
        $conflictDates = $this->roomConflictDates($roomIds, $startDate, $endDate, $startTime, $endTime);
        $availability = [];

        foreach (array_values(array_unique(array_map('intval', $roomIds))) as $roomId) {
            $blocked = $conflictDates[$roomId] ?? [];

            $availability[$roomId] = [
                'available' => empty($blocked),
                'blocked_dates' => array_map(
                    fn ($date) => Carbon::parse($date)->format('d/m/Y'),
                    $blocked
                ),
            ];
        }

        return $availability;
    }

    /**
     * Find the dates on which each room is occupied within the given range and time window.
     *
     * Conflicts are collected from bookings, other bookings' breakout rooms and approved events.
     *
     * @param  array<int, int>  $roomIds
     * @return array<int, array<int, string>> room id => list of Y-m-d blocked dates
     */
    private function roomConflictDates(array $roomIds, string $startDate, string $endDate, string $startTime, string $endTime, ?int $excludeEventId = null): array
    {
        $roomIds = array_values(array_unique(array_map('intval', array_filter($roomIds))));

        if (empty($roomIds)) {
            return [];
        }

        $startDate = Carbon::parse($startDate)->toDateString();
        $endDate = Carbon::parse($endDate)->toDateString();
        $startTime = $this->normalizeTime($startTime, '09:00:00');
        $endTime = $this->normalizeTime($endTime, '17:00:00');

        $blocked = [];

        // Bookings occupying the room directly
        $bookings = Booking::whereIn('room_id', $roomIds)
            ->where('booking_status', '!=', 'cancelled')
            ->whereBetween('booking_date', [$startDate, $endDate])
            ->where('start_time', '<', $endTime)
            ->where('end_time', '>', $startTime)
            ->get(['room_id', 'booking_date']);

        foreach ($bookings as $booking) {
            $blocked[(int) $booking->room_id][$booking->booking_date->format('Y-m-d')] = true;
        }

        // Rooms already used as another booking's breakout room
        $breakoutUsage = BookingBreakoutRoom::whereIn('room_id', $roomIds)
            ->whereHas('booking', function ($q) use ($startDate, $endDate, $startTime, $endTime) {
                $q->where('booking_status', '!=', 'cancelled')
                    ->whereBetween('booking_date', [$startDate, $endDate])
                    ->where('start_time', '<', $endTime)
                    ->where('end_time', '>', $startTime);
            })
            ->with('booking:id,booking_date')
            ->get(['room_id', 'booking_id']);

        foreach ($breakoutUsage as $usage) {
            if ($usage->booking) {
                $blocked[(int) $usage->room_id][$usage->booking->booking_date->format('Y-m-d')] = true;
            }
        }

        // Approved events, expanded across every date they occupy inside the range
        $events = Event::whereIn('room_id', $roomIds)
            ->where('status', 'approved')
            ->when($excludeEventId, fn ($q) => $q->where('id', '!=', $excludeEventId))
            ->where('start_date', '<=', $endDate)
            ->where('end_date', '>=', $startDate)
            ->where('start_time', '<', $endTime)
            ->where('end_time', '>', $startTime)
            ->get(['room_id', 'start_date', 'end_date']);

        foreach ($events as $event) {
            $cursor = Carbon::parse(max($event->start_date->format('Y-m-d'), $startDate))->startOfDay();
            $limit = Carbon::parse(min($event->end_date->format('Y-m-d'), $endDate))->startOfDay();

            while ($cursor->lte($limit)) {
                $blocked[(int) $event->room_id][$cursor->toDateString()] = true;
                $cursor->addDay();
            }
        }

        return array_map(fn ($dates) => array_keys($dates), $blocked);
    }

    private function checkConflict($roomId, $startDate, $endDate, $startTime, $endTime, $excludeEventId = null)
    {
        return !empty($this->roomConflictDates([$roomId], $startDate, $endDate, $startTime, $endTime, $excludeEventId));
    }
}