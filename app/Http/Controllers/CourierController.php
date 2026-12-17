<?php

namespace App\Http\Controllers;

use App\Models\Courier;
use App\Models\FrontDeskContact;
use App\Models\FrontDeskMatter;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CourierController extends Controller
{
    public function index(Request $request)
    {
        $todayCount = Courier::today()->count();
        $pendingCount = Courier::where('status', Courier::STATUS_PENDING)->count();
        $inTransitCount = Courier::whereIn('status', [Courier::STATUS_PROCESSED, Courier::STATUS_DISPATCHED])->count();
        $deliveredCount = Courier::where('status', Courier::STATUS_DELIVERED)->count();

        $couriers = Courier::with(['contact', 'matter', 'handedBy', 'processedBy', 'loggedBy'])
            ->when($request->search, function ($query, $search) {
                $query->where(function ($q) use ($search) {
                    $q->where('address_to', 'like', "%{$search}%")
                        ->orWhere('reference_number', 'like', "%{$search}%")
                        ->orWhere('tracking_number', 'like', "%{$search}%")
                        ->orWhere('courier_company', 'like', "%{$search}%")
                        ->orWhereHas('contact', fn ($cq) => $cq->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('matter', fn ($mq) => $mq->where('name', 'like', "%{$search}%"));
                });
            })
            ->when($request->status, fn ($query, $status) => $query->where('status', $status))
            ->when($request->date_from, fn ($query, $date) => $query->whereDate('date_handed', '>=', $date))
            ->when($request->date_to, fn ($query, $date) => $query->whereDate('date_handed', '<=', $date))
            ->orderBy('date_handed', 'desc')
            ->orderBy('created_at', 'desc')
            ->paginate(20);

        return view('front-desk.courier.index', compact(
            'couriers', 'todayCount', 'pendingCount', 'inTransitCount', 'deliveredCount'
        ));
    }

    public function create()
    {
        $matters = FrontDeskMatter::select('id', 'name')->orderBy('name')->get();
        $contacts = FrontDeskContact::select('id', 'name', 'company')->orderBy('name')->get();
        $users = User::orderBy('name')->get();

        return view('front-desk.courier.create', compact('matters', 'contacts', 'users'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate($this->rules());

        if (!empty($validated['contact_name'])) {
            $contact = FrontDeskContact::firstOrCreate(['name' => $validated['contact_name']]);
            $validated['contact_id'] = $contact->id;
        }

        if (!empty($validated['matter_name'])) {
            $matter = FrontDeskMatter::firstOrCreate(['name' => $validated['matter_name']]);
            $validated['matter_id'] = $matter->id;
        }

        unset($validated['contact_name'], $validated['matter_name']);

        $validated['doc_type'] = array_values(array_filter($validated['doc_type'], function ($value) {
            return !empty(trim($value));
        }));

        $validated['status'] = Courier::STATUS_PENDING;
        $validated['handed_by'] = $validated['handed_by'] ?? auth()->id();
        $validated['logged_by'] = auth()->id();

        $courier = Courier::create($validated);

        ActivityLogger::log('Courier', $courier->id, 'created', [
            'Addressee: ' . $courier->address_to,
            'Courier company: ' . ($courier->courier_company ?? '-'),
        ]);

        return redirect()->route('front-desk.courier.index')
            ->with('success', 'Courier item logged successfully.');
    }

    public function show(Courier $courier)
    {
        $courier->load(['contact', 'matter', 'handedBy', 'processedBy', 'loggedBy']);

        return view('front-desk.courier.show', compact('courier'));
    }

    public function edit(Courier $courier)
    {
        $matters = FrontDeskMatter::select('id', 'name')->orderBy('name')->get();
        $contacts = FrontDeskContact::select('id', 'name', 'company')->orderBy('name')->get();
        $users = User::orderBy('name')->get();
        $courier->load(['contact', 'matter', 'handedBy', 'processedBy', 'loggedBy']);

        return view('front-desk.courier.edit', compact('courier', 'matters', 'contacts', 'users'));
    }

    public function update(Request $request, Courier $courier)
    {
        $validated = $request->validate($this->rules());

        if (!empty($validated['contact_name'])) {
            $contact = FrontDeskContact::firstOrCreate(['name' => $validated['contact_name']]);
            $validated['contact_id'] = $contact->id;
        } else {
            $validated['contact_id'] = null;
        }

        if (!empty($validated['matter_name'])) {
            $matter = FrontDeskMatter::firstOrCreate(['name' => $validated['matter_name']]);
            $validated['matter_id'] = $matter->id;
        } else {
            $validated['matter_id'] = null;
        }

        unset($validated['contact_name'], $validated['matter_name']);

        $validated['doc_type'] = array_values(array_filter($validated['doc_type'], function ($value) {
            return !empty(trim($value));
        }));

        $newStatus = $validated['status'] ?? $courier->status;
        unset($validated['status']);

        $courier->update($validated);

        if ($newStatus !== $courier->status) {
            $this->applyStatus($courier->fresh(), $newStatus);
        }

        ActivityLogger::log('Courier', $courier->id, 'updated', [
            'Updated courier details',
        ]);

        return redirect()->route('front-desk.courier.show', $courier)
            ->with('success', 'Courier item updated successfully.');
    }

    public function updateStatus(Request $request, Courier $courier)
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(array_keys(Courier::STATUSES))],
        ]);

        $this->applyStatus($courier, $validated['status']);

        ActivityLogger::log('Courier', $courier->id, 'status_updated', [
            'Status: ' . $courier->fresh()->status_label,
        ]);

        return back()->with('success', 'Status updated to ' . $courier->fresh()->status_label . '.');
    }

    public function destroy(Courier $courier)
    {
        $courier->delete();

        ActivityLogger::log('Courier', $courier->id, 'deleted', [
            'Deleted courier item',
        ]);

        return redirect()->route('front-desk.courier.index')
            ->with('success', 'Courier item deleted.');
    }

    /**
     * Apply status side effects (processed/dispatched/delivered timestamps).
     */
    private function applyStatus(Courier $courier, string $status): void
    {
        $updates = ['status' => $status];

        if ($status !== Courier::STATUS_PENDING) {
            $updates['processed_by'] = auth()->id();
        }

        if ($status === Courier::STATUS_DISPATCHED && !$courier->dispatched_at) {
            $updates['dispatched_at'] = now();
        }

        if ($status === Courier::STATUS_DELIVERED) {
            if (!$courier->dispatched_at) {
                $updates['dispatched_at'] = now();
            }
            if (!$courier->delivered_at) {
                $updates['delivered_at'] = now();
            }
        }

        $courier->update($updates);
    }

    private function rules(): array
    {
        return [
            'date_handed' => 'required|date',
            'reference_number' => 'nullable|string|max:255',
            'contact_name' => 'nullable|string|max:255',
            'address_to' => 'required|string|max:255',
            'matter_name' => 'nullable|string|max:255',
            'case_reference' => 'nullable|string|max:20',
            'courier_company' => 'nullable|string|max:255',
            'tracking_number' => 'nullable|string|max:255',
            'handed_by' => 'nullable|exists:users,id',
            'doc_type' => 'required|array',
            'doc_type.*' => 'string|max:100',
            'details' => 'nullable|string',
            'remarks' => 'nullable|string',
            'status' => ['nullable', Rule::in(array_keys(Courier::STATUSES))],
        ];
    }
}
