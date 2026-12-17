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
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Carbon\Carbon;

class BookingController extends Controller
{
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
        $date = $request->get('date', Carbon::today()->toDateString());
        $pax = $request->get('pax');
        $size = $request->get('size');
        $roomId = $request->get('room_id');
        $session = $request->get('session');

        $rooms = collect();
        $existingBookings = collect();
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

        if ($rooms->isNotEmpty()) {
            $existingBookings = Booking::where('booking_date', $date)
                ->where('booking_status', '!=', 'cancelled')
                ->get()
                ->groupBy('room_id');
        }

        if ($roomId && $session) {
            $selectedRoom = Room::find($roomId);
            $features = $selectedRoom->features()->orderBy('name')->get();
            $allRooms = Room::where('status', 'active')->where('is_breakout', true)->where('id', '!=', $roomId)->orderedByType()->get();
            $contacts = Contact::orderBy('name')->get();

            // Mark breakout rooms that are already occupied on this date/session
            $sessionTimes = $this->sessionTimes($session);
            $breakoutConflicts = $this->getBreakoutConflicts(
                $allRooms->pluck('id')->all(),
                $date,
                $sessionTimes[0],
                $sessionTimes[1]
            );

            $breakoutBlocked = [];
            foreach ($breakoutConflicts as $conflictingRoomId => $sources) {
                $reasons = [];
                if (!empty($sources['booking_ids'])) $reasons[] = 'Booking';
                if (!empty($sources['breakout_booking_ids'])) $reasons[] = 'Breakout';
                if (!empty($sources['event_ids'])) $reasons[] = 'Event';
                $breakoutBlocked[$conflictingRoomId] = implode(' / ', $reasons);
            }

            return view('bookings.create', compact(
                'date', 'pax', 'size', 'sizeLabel', 'displayPax',
                'rooms', 'existingBookings', 'selectedRoom', 'session',
                'features', 'allRooms', 'contacts', 'breakoutBlocked'
            ));
        }

        return view('bookings.create', compact(
            'date', 'pax', 'size', 'sizeLabel', 'displayPax',
            'rooms', 'existingBookings'
        ));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'booking_id' => [
                'required',
                'string',
                Rule::unique('bookings', 'booking_id')->whereNull('deleted_at'),
            ],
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
            'booking_status' => 'required|in:tentative,confirmed',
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

        $breakoutConflicts = $this->getBreakoutConflicts(
            $breakoutIds,
            $validated['booking_date'],
            $times[0],
            $times[1]
        );

        if (!empty($breakoutConflicts)) {
            Log::warning('Breakout room conflict blocked booking creation', [
                'booking_id_input' => $validated['booking_id'],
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

        $booking = Booking::create([
            'booking_id' => $validated['booking_id'],
            'case_id' => $case?->id,
            'room_id' => $validated['room_id'],
            'booking_date' => $validated['booking_date'],
            'session_type' => $validated['session_type'],
            'start_time' => $times[0],
            'end_time' => $times[1],
            'booking_type' => 'external',
            'number_of_attendees' => $validated['number_of_attendees'],
            'booking_status' => $validated['booking_status'],
            'billing_status' => 'pending',
            'special_requirements' => $validated['special_requirements'],
            'internal_notes' => $validated['internal_notes'],
            'booked_by' => auth()->id(),
        ]);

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

        if ($validated['features']) {
            foreach ($validated['features'] as $featureId) {
                BookingFeature::create(['booking_id' => $booking->id, 'feature_id' => $featureId]);
            }
        }

        foreach ($breakoutIds as $breakoutRoomId) {
            BookingBreakoutRoom::create(['booking_id' => $booking->id, 'room_id' => $breakoutRoomId]);
        }

        return redirect()->route('bookings.index')->with('success', 'Booking created successfully.');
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
