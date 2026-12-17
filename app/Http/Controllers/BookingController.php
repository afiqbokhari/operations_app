<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Event;
use App\Models\Room;
use App\Models\Cases;
use App\Models\Contact;
use App\Models\Feature;
use App\Models\BookingParticipant;
use App\Models\BookingFeature;
use App\Models\BookingBreakoutRoom;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

class BookingController extends Controller
{
    /**
     * Maximum number of days (inclusive) a booking date range may span.
     */
    private const MAX_RANGE_DAYS = 30;

    public function index(Request $request)
    {
        $bookings = Booking::with(['room', 'case', 'participants.contact'])
            ->when($request->search, function ($query, $search) {
                $query->where('booking_id', 'like', "%{$search}%")
                    ->orWhereHas('case', function ($q) use ($search) {
                        $q->where('reference_number', 'like', "%{$search}%");
                    });
            })
            ->when($request->status, function ($query, $status) {
                $query->where('booking_status', $status);
            })
            ->when($request->date_from, function ($query, $date) {
                $query->where('booking_date', '>=', $date);
            })
            ->when($request->date_to, function ($query, $date) {
                $query->where('booking_date', '<=', $date);
            })
            ->orderBy('created_at', 'desc')
            ->orderBy('start_time')
            ->paginate(20);

        return view('bookings.index', compact('bookings'));
    }

    public function create(Request $request)
    {
        [$dateFrom, $dateTo, $date] = $this->resolveDateRange($request);
        $pax = $request->get('pax');
        $size = $request->get('size');
        $roomId = $request->get('room_id');
        $session = $request->get('session');

        $rooms = collect();
        $roomAvailability = [];
        $selectedRoom = null;
        $sizeLabel = '';
        $displayPax = null;

        $capacityMap = [
            'small' => [10],
            'medium' => [14],
            'large' => [22],
            'seminar' => [50],
            'auditorium' => [182],
        ];

        if ($size && isset($capacityMap[$size])) {
            $rooms = Room::where('status', 'active')
                ->whereIn('capacity', $capacityMap[$size])
                ->orderedByType()
                ->get();
            $displayPax = $capacityMap[$size][0];
            $sizeLabel = ucfirst($size);
        } elseif ($pax) {
            $rooms = Room::where('status', 'active')
                ->where('capacity', '>=', $pax)
                ->orderedByType()
                ->get();
            $displayPax = $pax;
        }

        $rangeDates = $this->dateRange($dateFrom, $dateTo);
        $rangeLabel = count($rangeDates) > 1
            ? Carbon::parse($dateFrom)->format('d/m/Y') . ' – ' . Carbon::parse($dateTo)->format('d/m/Y')
            : Carbon::parse($dateFrom)->format('d/m/Y');

        if ($rooms->isNotEmpty()) {
            // Per-room, per-session availability across every date in the range
            $roomAvailability = $this->buildRoomAvailability($rooms->pluck('id')->all(), $rangeDates);
        }

        if ($roomId && $session) {
            $selectedRoom = Room::find($roomId);
            $features = $selectedRoom->features()->orderBy('name')->get();
            $allRooms = Room::where('status', 'active')->where('is_breakout', true)->where('id', '!=', $roomId)->orderedByType()->get();
            $contacts = Contact::orderBy('name')->get();

            // Mark breakout rooms occupied on ANY date of the range for this session
            $breakoutBlocked = $this->rangeBreakoutBlocked(
                $allRooms->pluck('id')->all(),
                $rangeDates,
                $session
            );

            return view('bookings.create', compact(
                'date', 'dateFrom', 'dateTo', 'rangeDates', 'rangeLabel', 'pax', 'size', 'sizeLabel', 'displayPax',
                'rooms', 'roomAvailability', 'selectedRoom', 'session',
                'features', 'allRooms', 'contacts', 'breakoutBlocked'
            ));
        }

        return view('bookings.create', compact(
            'date', 'dateFrom', 'dateTo', 'rangeDates', 'rangeLabel', 'pax', 'size', 'sizeLabel', 'displayPax',
            'rooms', 'roomAvailability'
        ));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'booking_id' => 'required|string',
            'room_id' => 'required|exists:rooms,id',
            'booking_date' => 'nullable|date',
            'date_from' => 'nullable|date',
            'date_to' => 'nullable|date|after_or_equal:date_from',
            'session_type' => 'required|in:full_day,half_am,half_pm',
            'case_reference' => 'nullable|string',
            'claimant' => 'nullable|string',
            'claimant_solicitor' => 'nullable|string',
            'respondent' => 'nullable|string',
            'respondent_solicitor' => 'nullable|string',
            'arbitrators' => 'nullable|string',
            'number_of_attendees' => 'nullable|integer',
            'booking_status' => 'required|in:tentative,confirmed',
            'features' => 'nullable|array',
            'breakout_rooms' => 'nullable|array',
            'breakout_rooms.*' => 'nullable|integer|exists:rooms,id',
            'special_requirements' => 'nullable|string',
            'internal_notes' => 'nullable|string',
        ]);

        $dateFromInput = $validated['date_from'] ?? $validated['booking_date'] ?? Carbon::today()->toDateString();
        $dateToInput = $validated['date_to'] ?? $dateFromInput;

        $dateFrom = Carbon::parse($dateFromInput)->startOfDay();
        $dateTo = Carbon::parse($dateToInput)->startOfDay();

        if ($dateTo->lt($dateFrom)) {
            $dateTo = $dateFrom->copy();
        }

        if ($dateFrom->diffInDays($dateTo) > self::MAX_RANGE_DAYS) {
            return back()->withInput()->with('error', 'The booking date range cannot exceed ' . (self::MAX_RANGE_DAYS + 1) . ' days.');
        }

        $dates = $this->dateRange($dateFrom->toDateString(), $dateTo->toDateString());
        $isRange = count($dates) > 1;

        $times = $this->sessionTimes($validated['session_type']);
        $roomId = (int) $validated['room_id'];

        $breakoutIds = $this->normalizeBreakoutRoomIds($validated['breakout_rooms'] ?? []);

        if (in_array($roomId, $breakoutIds, true)) {
            return back()->withInput()->with('error', 'The main room cannot also be selected as a breakout room.');
        }

        // One booking row per date; range bookings get a -YYYYMMDD suffix on the booking ID.
        $bookingIds = [];
        foreach ($dates as $date) {
            $bookingIds[$date] = $isRange
                ? $validated['booking_id'] . '-' . Carbon::parse($date)->format('Ymd')
                : $validated['booking_id'];
        }

        $existingIds = Booking::whereIn('booking_id', array_values($bookingIds))
            ->pluck('booking_id')
            ->all();

        if (!empty($existingIds)) {
            return back()->withInput()->with('error', 'Booking ID already exists: ' . implode(', ', $existingIds) . '.');
        }

        // Validate the room and breakout rooms for EVERY date before writing anything.
        $roomConflictDates = [];
        $breakoutConflictsByDate = [];

        foreach ($dates as $date) {
            $conflicts = $this->getBreakoutConflicts(
                array_merge([$roomId], $breakoutIds),
                $date,
                $times[0],
                $times[1]
            );

            if (isset($conflicts[$roomId])) {
                $roomConflictDates[] = $date;
                unset($conflicts[$roomId]);
            }

            if (!empty($conflicts)) {
                $breakoutConflictsByDate[$date] = $conflicts;
            }
        }

        if (!empty($roomConflictDates)) {
            return back()->withInput()->with('error', $isRange
                ? 'This room is already booked on: ' . $this->formatDateList($roomConflictDates) . '.'
                : 'This room is already booked for the selected time.');
        }

        if (!empty($breakoutConflictsByDate)) {
            Log::warning('Breakout room conflict blocked booking creation', [
                'booking_id_input' => $validated['booking_id'],
                'main_room_id' => $roomId,
                'date_from' => $dateFrom->toDateString(),
                'date_to' => $dateTo->toDateString(),
                'session_type' => $validated['session_type'],
                'times' => $times,
                'requested_breakout_rooms' => $breakoutIds,
                'conflicts' => $breakoutConflictsByDate,
                'user_id' => auth()->id(),
            ]);

            return back()->withInput()->with('error', $this->breakoutConflictErrorForDates($breakoutConflictsByDate));
        }

        $case = null;
        if (!empty($validated['case_reference'])) {
            $case = Cases::firstOrCreate(
                ['reference_number' => $validated['case_reference']],
                ['status' => 'active']
            );
        }

        $findOrCreateContact = function ($name) {
            if (!$name) return null;
            return Contact::firstOrCreate(['name' => $name], ['type' => 'individual']);
        };

        DB::transaction(function () use ($validated, $dates, $bookingIds, $times, $roomId, $breakoutIds, $case, $findOrCreateContact) {
            foreach ($dates as $date) {
                $booking = Booking::create([
                    'booking_id' => $bookingIds[$date],
                    'case_id' => $case?->id,
                    'room_id' => $roomId,
                    'booking_date' => $date,
                    'session_type' => $validated['session_type'],
                    'start_time' => $times[0],
                    'end_time' => $times[1],
                    'booking_type' => 'external',
                    'number_of_attendees' => $validated['number_of_attendees'] ?? null,
                    'booking_status' => $validated['booking_status'],
                    'billing_status' => 'pending',
                    'special_requirements' => $validated['special_requirements'] ?? null,
                    'internal_notes' => $validated['internal_notes'] ?? null,
                    'booked_by' => auth()->id(),
                ]);

                $this->attachBookingDetails($booking, $validated, $breakoutIds, $findOrCreateContact);
            }
        });

        $count = count($dates);

        return redirect()->route('bookings.index')->with('success', $count > 1
            ? "{$count} bookings created successfully for {$dateFrom->format('d/m/Y')} – {$dateTo->format('d/m/Y')}."
            : 'Booking created successfully.');
    }

    /**
     * Persist the participant, feature and breakout room links for a booking.
     */
    private function attachBookingDetails(Booking $booking, array $validated, array $breakoutIds, callable $findOrCreateContact): void
    {
        $participantRoles = [
            'claimant' => 'claimant',
            'claimant_solicitor' => 'claimant_solicitor',
            'respondent' => 'respondent',
            'respondent_solicitor' => 'respondent_solicitor',
        ];

        $order = 0;
        foreach ($participantRoles as $field => $role) {
            if ($contact = $findOrCreateContact($validated[$field] ?? null)) {
                BookingParticipant::create([
                    'booking_id' => $booking->id,
                    'contact_id' => $contact->id,
                    'role' => $role,
                    'display_order' => $order,
                ]);
            }
            $order++;
        }

        if (!empty($validated['arbitrators'])) {
            $arbNames = explode(',', $validated['arbitrators']);
            foreach ($arbNames as $i => $name) {
                $name = trim($name);
                if ($name) {
                    $contact = $findOrCreateContact($name);
                    BookingParticipant::create([
                        'booking_id' => $booking->id,
                        'contact_id' => $contact->id,
                        'role' => $i === 0 ? 'presiding_arbitrator' : 'co_arbitrator',
                        'display_order' => $i + 4,
                    ]);
                }
            }
        }

        foreach ($validated['features'] ?? [] as $featureId) {
            BookingFeature::create(['booking_id' => $booking->id, 'feature_id' => $featureId]);
        }

        foreach ($breakoutIds as $breakoutRoomId) {
            BookingBreakoutRoom::create(['booking_id' => $booking->id, 'room_id' => $breakoutRoomId]);
        }
    }

    public function edit(Booking $booking)
    {
        $booking->load(['room', 'case', 'participants.contact', 'features', 'breakoutRooms.room']);

        $viewMode = request()->has('view');
        $date = $booking->booking_date->format('Y-m-d');
        $selectedRoom = $booking->room;
        $session = $booking->session_type;
        $features = $selectedRoom->features()->orderBy('name')->get();
        $allRooms = Room::where('status', 'active')->where('is_breakout', true)->where('id', '!=', $selectedRoom->id)->orderedByType()->get();
        $contacts = Contact::orderBy('name')->get();

        $logs = \App\Models\ActivityLog::where('entity_type', 'Booking')
            ->where('entity_id', $booking->id)
            ->with('user')
            ->orderBy('created_at', 'desc')
            ->get();

        return view('bookings.edit', compact(
            'booking', 'date', 'selectedRoom', 'session',
            'features', 'allRooms', 'contacts', 'logs', 'viewMode'
        ));
    }

    public function update(Request $request, Booking $booking)
    {
        $validated = $request->validate([
            'booking_id' => 'required|string',
            'room_id' => 'required|exists:rooms,id',
            'booking_date' => 'required|date',
            'session_type' => 'required|in:full_day,half_am,half_pm',
            'case_reference' => 'nullable|string',
            'claimant' => 'nullable|string',
            'claimant_solicitor' => 'nullable|string',
            'respondent' => 'nullable|string',
            'respondent_solicitor' => 'nullable|string',
            'arbitrators' => 'nullable|string',
            'number_of_attendees' => 'nullable|integer',
            'booking_status' => 'required|in:tentative,confirmed,completed,cancelled',
            'features' => 'nullable|array',
            'breakout_rooms' => 'nullable|array',
            'breakout_rooms.*' => 'nullable|integer|exists:rooms,id',
            'special_requirements' => 'nullable|string',
            'internal_notes' => 'nullable|string',
        ]);

        $times = $this->sessionTimes($validated['session_type']);

        $conflict = Booking::where('room_id', $validated['room_id'])
            ->where('booking_date', $validated['booking_date'])
            ->where('booking_status', '!=', 'cancelled')
            ->where('id', '!=', $booking->id)
            ->where(function ($q) use ($times) {
                $q->where('start_time', '<', $times[1])
                ->where('end_time', '>', $times[0]);
            })
            ->exists();

        if ($conflict) {
            return back()->withInput()->with('error', 'This room is already booked for the selected time.');
        }

        $breakoutIds = $this->normalizeBreakoutRoomIds($validated['breakout_rooms'] ?? []);

        if (in_array((int) $validated['room_id'], $breakoutIds, true)) {
            return back()->withInput()->with('error', 'The main room cannot also be selected as a breakout room.');
        }

        if ($validated['booking_status'] !== 'cancelled') {
            $breakoutConflicts = $this->getBreakoutConflicts(
                $breakoutIds,
                $validated['booking_date'],
                $times[0],
                $times[1],
                $booking->id
            );

            if (!empty($breakoutConflicts)) {
                Log::warning('Breakout room conflict blocked booking update', [
                    'booking_record_id' => $booking->id,
                    'booking_id' => $booking->booking_id,
                    'main_room_id' => $validated['room_id'],
                    'date' => $validated['booking_date'],
                    'session_type' => $validated['session_type'],
                    'times' => $times,
                    'requested_breakout_rooms' => $breakoutIds,
                    'conflicts' => $breakoutConflicts,
                    'user_id' => auth()->id(),
                ]);

                return back()->withInput()->with('error', $this->breakoutConflictError($breakoutConflicts));
            }
        }

        $case = null;
        if ($validated['case_reference']) {
            $case = Cases::firstOrCreate(
                ['reference_number' => $validated['case_reference']],
                ['status' => 'active']
            );
        }

        $findOrCreateContact = function ($name) {
            if (!$name) return null;
            return Contact::firstOrCreate(['name' => $name], ['type' => 'individual']);
        };

        $changes = [];

        // Features
        $oldFeatures = $booking->features->pluck('name')->sort()->values()->toArray();
        $booking->features()->sync($validated['features'] ?? []);
        $newFeatures = $booking->features()->pluck('name')->sort()->values()->toArray();
        $change = \App\Services\ActivityLogger::compare($oldFeatures, $newFeatures, 'Features');
        if ($change) $changes[] = $change;

        // Breakout rooms
        $oldBR = $booking->breakoutRooms->pluck('room.room_code')->sort()->values()->toArray();
        $booking->breakoutRooms()->delete();
        foreach ($breakoutIds as $breakoutRoomId) {
            BookingBreakoutRoom::create(['booking_id' => $booking->id, 'room_id' => $breakoutRoomId]);
        }
        $newBR = \App\Models\BookingBreakoutRoom::where('booking_id', $booking->id)
            ->with('room')->get()->pluck('room.room_code')->sort()->values()->toArray();
        $change = \App\Services\ActivityLogger::compare($oldBR, $newBR, 'Breakout Rooms');
        if ($change) $changes[] = $change;

        // Participants
        $oldParticipants = $booking->participants->map(fn($p) => $p->role . ': ' . $p->contact->name)->sort()->values()->toArray();
        $booking->participants()->delete();

        if ($contact = $findOrCreateContact($validated['claimant'])) {
            BookingParticipant::create(['booking_id' => $booking->id, 'contact_id' => $contact->id, 'role' => 'claimant', 'display_order' => 0]);
        }
        if ($contact = $findOrCreateContact($validated['claimant_solicitor'])) {
            BookingParticipant::create(['booking_id' => $booking->id, 'contact_id' => $contact->id, 'role' => 'claimant_solicitor', 'display_order' => 1]);
        }
        if ($contact = $findOrCreateContact($validated['respondent'])) {
            BookingParticipant::create(['booking_id' => $booking->id, 'contact_id' => $contact->id, 'role' => 'respondent', 'display_order' => 2]);
        }
        if ($contact = $findOrCreateContact($validated['respondent_solicitor'])) {
            BookingParticipant::create(['booking_id' => $booking->id, 'contact_id' => $contact->id, 'role' => 'respondent_solicitor', 'display_order' => 3]);
        }

        if ($validated['arbitrators']) {
            $arbNames = explode(',', $validated['arbitrators']);
            foreach ($arbNames as $i => $name) {
                $name = trim($name);
                if ($name) {
                    $contact = $findOrCreateContact($name);
                    BookingParticipant::create([
                        'booking_id' => $booking->id,
                        'contact_id' => $contact->id,
                        'role' => $i === 0 ? 'presiding_arbitrator' : 'co_arbitrator',
                        'display_order' => $i + 4,
                    ]);
                }
            }
        }

        $booking->load('participants.contact');
        $newParticipants = $booking->participants->map(fn($p) => $p->role . ': ' . $p->contact->name)->sort()->values()->toArray();
        $change = \App\Services\ActivityLogger::compare($oldParticipants, $newParticipants, 'Participants');
        if ($change) $changes[] = $change;

        $booking->update([
            'booking_id' => $validated['booking_id'],
            'case_id' => $case?->id,
            'room_id' => $validated['room_id'],
            'booking_date' => $validated['booking_date'],
            'session_type' => $validated['session_type'],
            'start_time' => $times[0],
            'end_time' => $times[1],
            'number_of_attendees' => $validated['number_of_attendees'],
            'booking_status' => $validated['booking_status'],
            'special_requirements' => $validated['special_requirements'],
            'internal_notes' => $validated['internal_notes'],
        ]);

        if (!empty($changes)) {
            \App\Services\ActivityLogger::log('Booking', $booking->id, 'updated', $changes);
        }

        return redirect()->route('bookings.edit', $booking)->with('success', 'Booking updated successfully.');
    }

    public function cancel(Booking $booking)
    {
        if ($booking->booking_status === 'cancelled') {
            return redirect()->route('bookings.index')->with('error', 'Booking is already cancelled.');
        }

        $oldStatus = $booking->booking_status;

        $booking->update(['booking_status' => 'cancelled']);

        \App\Services\ActivityLogger::log(
            'Booking',
            $booking->id,
            'updated',
            ['Status: ' . ucfirst($oldStatus) . ' → Cancelled']
        );

        return redirect()->route('bookings.index')->with('success', 'Booking cancelled.');
    }

    public function destroy(Booking $booking)
    {
        $booking->delete();

        return redirect()->route('bookings.index')->with('success', 'Booking deleted.');
    }

    public function trashed(Request $request)
    {
        $bookings = Booking::onlyTrashed()
            ->with(['room', 'case', 'participants.contact'])
            ->when($request->search, function ($query, $search) {
                $query->where(function ($q) use ($search) {
                    $q->where('booking_id', 'like', "%{$search}%")
                        ->orWhereHas('case', function ($cq) use ($search) {
                            $cq->where('reference_number', 'like', "%{$search}%");
                        });
                });
            })
            ->orderByDesc('deleted_at')
            ->paginate(20)
            ->withQueryString();

        return view('bookings.trashed', compact('bookings'));
    }

    public function restore(int $id)
    {
        $booking = Booking::onlyTrashed()->findOrFail($id);

        $conflict = Booking::where('room_id', $booking->room_id)
            ->where('booking_date', $booking->booking_date->toDateString())
            ->where('booking_status', '!=', 'cancelled')
            ->where('start_time', '<', $booking->end_time)
            ->where('end_time', '>', $booking->start_time)
            ->exists();

        if ($conflict) {
            return redirect()->route('bookings.trashed')
                ->with('error', 'Cannot restore: this room is already booked for the selected time.');
        }

        $breakoutConflicts = $this->getBreakoutConflicts(
            $booking->breakoutRooms()->pluck('room_id')->all(),
            $booking->booking_date->toDateString(),
            $booking->start_time,
            $booking->end_time
        );

        if (!empty($breakoutConflicts)) {
            Log::warning('Breakout room conflict blocked booking restore', [
                'booking_record_id' => $booking->id,
                'booking_id' => $booking->booking_id,
                'date' => $booking->booking_date->toDateString(),
                'times' => [$booking->start_time, $booking->end_time],
                'conflicts' => $breakoutConflicts,
                'user_id' => auth()->id(),
            ]);

            return redirect()->route('bookings.trashed')
                ->with('error', 'Cannot restore: ' . $this->breakoutConflictError($breakoutConflicts));
        }

        $booking->restore();

        return redirect()->route('bookings.trashed')->with('success', 'Booking restored successfully.');
    }

    public function forceDelete(int $id)
    {
        $booking = Booking::onlyTrashed()->findOrFail($id);

        $booking->participants()->delete();
        $booking->breakoutRooms()->delete();
        $booking->features()->detach();
        $booking->forceDelete();

        return redirect()->route('bookings.trashed')->with('success', 'Booking permanently deleted.');
    }

    /**
     * Resolve and normalise the requested booking date range.
     *
     * Accepts date_from/date_to (range mode) with a fallback to the legacy single `date` param.
     *
     * @return array{0: string, 1: string, 2: string} [dateFrom, dateTo, single date]
     */
    private function resolveDateRange(Request $request): array
    {
        $fallback = Carbon::today()->toDateString();

        $fromInput = $request->get('date_from', $request->get('date', $fallback));
        $toInput = $request->get('date_to', $request->get('date', $fromInput));

        try {
            $from = Carbon::parse($fromInput)->startOfDay();
        } catch (\Exception $e) {
            $from = Carbon::today();
        }

        try {
            $to = Carbon::parse($toInput)->startOfDay();
        } catch (\Exception $e) {
            $to = $from->copy();
        }

        if ($to->lt($from)) {
            $to = $from->copy();
        }

        if ($from->diffInDays($to) > self::MAX_RANGE_DAYS) {
            $to = $from->copy()->addDays(self::MAX_RANGE_DAYS);
        }

        $fromString = $from->toDateString();

        return [$fromString, $to->toDateString(), $fromString];
    }

    /**
     * Expand an inclusive date range into a list of Y-m-d date strings.
     *
     * @return array<int, string>
     */
    private function dateRange(string $dateFrom, string $dateTo): array
    {
        $dates = [];
        $cursor = Carbon::parse($dateFrom)->startOfDay();
        $end = Carbon::parse($dateTo)->startOfDay();

        while ($cursor->lte($end)) {
            $dates[] = $cursor->toDateString();
            $cursor->addDay();
        }

        return $dates;
    }

    /**
     * Format a list of Y-m-d dates as d/m/Y for user-facing messages.
     *
     * @param  array<int, string>  $dates
     */
    private function formatDateList(array $dates): string
    {
        return implode(', ', array_map(
            fn ($date) => Carbon::parse($date)->format('d/m/Y'),
            $dates
        ));
    }

    /**
     * Build a per-room, per-session availability matrix across the given dates.
     *
     * A session is "available" only when the room is free on EVERY date in the range.
     * Conflicts are collected from main-room bookings, other bookings' breakout rooms and approved events.
     *
     * @param  array<int, int>  $roomIds
     * @param  array<int, string>  $dates
     * @return array<int, array<string, array{available: bool, blocked_dates: array<int, string>}>>
     */
    private function buildRoomAvailability(array $roomIds, array $dates): array
    {
        $roomIds = array_values(array_unique(array_map('intval', $roomIds)));

        if (empty($roomIds) || empty($dates)) {
            return [];
        }

        $first = $dates[0];
        $last = end($dates);

        // [roomId][Y-m-d][] = [start_time, end_time]
        $busyWindows = array_fill_keys($roomIds, []);

        $bookings = Booking::whereIn('room_id', $roomIds)
            ->whereBetween('booking_date', [$first, $last])
            ->where('booking_status', '!=', 'cancelled')
            ->get(['room_id', 'booking_date', 'start_time', 'end_time']);

        foreach ($bookings as $booking) {
            $busyWindows[(int) $booking->room_id][$booking->booking_date->format('Y-m-d')][] = [
                $booking->start_time,
                $booking->end_time,
            ];
        }

        $breakoutUsage = BookingBreakoutRoom::whereIn('room_id', $roomIds)
            ->whereHas('booking', function ($q) use ($first, $last) {
                $q->whereBetween('booking_date', [$first, $last])
                    ->where('booking_status', '!=', 'cancelled');
            })
            ->with('booking:id,booking_date,start_time,end_time')
            ->get(['room_id', 'booking_id']);

        foreach ($breakoutUsage as $usage) {
            if (!$usage->booking) {
                continue;
            }

            $busyWindows[(int) $usage->room_id][$usage->booking->booking_date->format('Y-m-d')][] = [
                $usage->booking->start_time,
                $usage->booking->end_time,
            ];
        }

        $events = Event::whereIn('room_id', $roomIds)
            ->where('status', 'approved')
            ->where('start_date', '<=', $last)
            ->where('end_date', '>=', $first)
            ->get(['room_id', 'start_date', 'end_date', 'start_time', 'end_time']);

        foreach ($events as $event) {
            $eventStart = $event->start_date->format('Y-m-d');
            $eventEnd = $event->end_date->format('Y-m-d');
            $cursor = Carbon::parse(max($eventStart, $first))->startOfDay();
            $limit = Carbon::parse(min($eventEnd, $last))->startOfDay();

            while ($cursor->lte($limit)) {
                $busyWindows[(int) $event->room_id][$cursor->toDateString()][] = [
                    $event->start_time,
                    $event->end_time,
                ];
                $cursor->addDay();
            }
        }

        $availability = [];

        foreach ($roomIds as $roomId) {
            foreach (['full_day', 'half_am', 'half_pm'] as $session) {
                [$sessionStart, $sessionEnd] = $this->sessionTimes($session);
                $blocked = [];

                foreach ($dates as $date) {
                    foreach ($busyWindows[$roomId][$date] ?? [] as [$startTime, $endTime]) {
                        if ($startTime < $sessionEnd && $endTime > $sessionStart) {
                            $blocked[] = $date;
                            break;
                        }
                    }
                }

                $availability[$roomId][$session] = [
                    'available' => empty($blocked),
                    'blocked_dates' => array_map(fn ($d) => Carbon::parse($d)->format('d/m/Y'), $blocked),
                ];
            }
        }

        return $availability;
    }

    /**
     * Determine which breakout rooms are occupied on ANY date of the range for the session.
     *
     * @param  array<int, int>  $roomIds
     * @param  array<int, string>  $dates
     * @return array<int, string> room id => reason label (e.g. "Booking / Event")
     */
    private function rangeBreakoutBlocked(array $roomIds, array $dates, string $session): array
    {
        $roomIds = array_values(array_unique(array_map('intval', array_filter($roomIds))));

        if (empty($roomIds) || empty($dates)) {
            return [];
        }

        [$sessionStart, $sessionEnd] = $this->sessionTimes($session);
        $reasons = [];

        foreach ($dates as $date) {
            $conflicts = $this->getBreakoutConflicts($roomIds, $date, $sessionStart, $sessionEnd);

            foreach ($conflicts as $conflictingRoomId => $sources) {
                if (!empty($sources['booking_ids'])) $reasons[$conflictingRoomId]['Booking'] = true;
                if (!empty($sources['breakout_booking_ids'])) $reasons[$conflictingRoomId]['Breakout'] = true;
                if (!empty($sources['event_ids'])) $reasons[$conflictingRoomId]['Event'] = true;
            }
        }

        $blocked = [];
        foreach ($reasons as $roomId => $labels) {
            $blocked[$roomId] = implode(' / ', array_keys($labels));
        }

        return $blocked;
    }

    /**
     * Build a user-facing error message listing conflicting breakout room codes per date.
     *
     * @param  array<string, array<int, array<string, array<int, mixed>>>>  $conflictsByDate
     */
    private function breakoutConflictErrorForDates(array $conflictsByDate): string
    {
        $roomIds = [];

        foreach ($conflictsByDate as $conflicts) {
            $roomIds = array_merge($roomIds, array_keys($conflicts));
        }

        $roomCodes = Room::whereIn('id', array_unique($roomIds))->pluck('room_code', 'id');

        $parts = [];
        foreach ($conflictsByDate as $date => $conflicts) {
            $labels = collect(array_keys($conflicts))
                ->map(fn ($id) => $roomCodes[$id] ?? ('Room #' . $id))
                ->implode(', ');

            $parts[] = $labels . ' (' . Carbon::parse($date)->format('d/m/Y') . ')';
        }

        return 'Breakout room(s) already booked for the selected time: ' . implode('; ', $parts) . '.';
    }

    /**
     * Resolve the time window for a booking session type.
     */
    private function sessionTimes(?string $session): array
    {
        return match ($session) {
            'full_day' => ['09:00:00', '17:00:00'],
            'half_am' => ['09:00:00', '13:00:00'],
            'half_pm' => ['14:00:00', '17:00:00'],
            default => ['09:00:00', '17:00:00'],
        };
    }

    /**
     * Normalize a submitted breakout_rooms[] array into unique, non-empty room IDs.
     */
    private function normalizeBreakoutRoomIds($breakoutRooms): array
    {
        if (!is_array($breakoutRooms)) {
            return [];
        }

        return array_values(array_unique(array_map(
            'intval',
            array_filter($breakoutRooms, fn ($id) => $id !== null && $id !== '')
        )));
    }

    /**
     * Find rooms that are already occupied for the given date and time window,
     * checking main-room bookings, other bookings' breakout rooms, and approved events.
     *
     * @return array<int, array{booking_ids?: array<int, string>, breakout_booking_ids?: array<int, string>, event_ids?: array<int, string>}>
     */
    private function getBreakoutConflicts(array $roomIds, string $date, string $startTime, string $endTime, ?int $excludeBookingId = null): array
    {
        $roomIds = array_values(array_unique(array_map('intval', array_filter($roomIds))));

        if (empty($roomIds)) {
            return [];
        }

        $mainConflicts = Booking::whereIn('room_id', $roomIds)
            ->where('booking_date', $date)
            ->where('booking_status', '!=', 'cancelled')
            ->when($excludeBookingId, fn ($q) => $q->where('id', '!=', $excludeBookingId))
            ->where('start_time', '<', $endTime)
            ->where('end_time', '>', $startTime)
            ->get(['id', 'booking_id', 'room_id']);

        $breakoutConflicts = BookingBreakoutRoom::whereIn('room_id', $roomIds)
            ->whereHas('booking', function ($q) use ($date, $startTime, $endTime, $excludeBookingId) {
                $q->where('booking_date', $date)
                    ->where('booking_status', '!=', 'cancelled')
                    ->when($excludeBookingId, fn ($q2) => $q2->where('id', '!=', $excludeBookingId))
                    ->where('start_time', '<', $endTime)
                    ->where('end_time', '>', $startTime);
            })
            ->with('booking:id,booking_id')
            ->get(['id', 'booking_id', 'room_id']);

        $eventConflicts = Event::whereIn('room_id', $roomIds)
            ->where('status', 'approved')
            ->where('start_date', '<=', $date)
            ->where('end_date', '>=', $date)
            ->where('start_time', '<', $endTime)
            ->where('end_time', '>', $startTime)
            ->get(['id', 'event_name', 'room_id']);

        $conflicts = [];

        foreach ($mainConflicts as $booking) {
            $conflicts[$booking->room_id]['booking_ids'][] = $booking->booking_id;
        }

        foreach ($breakoutConflicts as $breakout) {
            $conflicts[$breakout->room_id]['breakout_booking_ids'][] = $breakout->booking?->booking_id ?? ('#' . $breakout->booking_id);
        }

        foreach ($eventConflicts as $event) {
            $conflicts[$event->room_id]['event_ids'][] = $event->event_name;
        }

        return $conflicts;
    }

    /**
     * Build a user-facing error message listing the conflicting breakout room codes.
     */
    private function breakoutConflictError(array $conflicts): string
    {
        $roomCodes = Room::whereIn('id', array_keys($conflicts))->pluck('room_code', 'id');

        $labels = collect(array_keys($conflicts))
            ->map(fn ($id) => $roomCodes[$id] ?? ('Room #' . $id))
            ->implode(', ');

        return 'Breakout room(s) already booked for the selected time: ' . $labels . '.';
    }
}
