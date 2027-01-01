<?php

namespace App\Http\Controllers;

use App\Models\CalendarEvent;
use App\Models\CalendarEventAttendee;
use App\Models\Contact;
use App\Models\GroupMembership;
use App\Support\CsvExport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CalendarEventController extends Controller
{
    /**
     * List events for FullCalendar (date range filter).
     * GET /api/calendar/events?start=&end=&category=
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', CalendarEvent::class);

        $start = $request->query('start');
        $end = $request->query('end');

        if (! $start || ! $end) {
            return response()->json(['error' => 'start and end parameters required'], 400);
        }

        $query = CalendarEvent::forDateRange($start, $end)
            ->withCount([
                'attendees',
                'attendees as attended_count' => fn ($q) => $q->where('status', CalendarEventAttendee::STATUS_ATTENDED),
            ]);

        // Optional category filter
        if ($request->query('category')) {
            $query->byCategory($request->query('category'));
        }

        $events = $query->get()->map(fn ($e) => $e->toFullCalendarEvent());

        return response()->json($events->values());
    }

    /**
     * Create a new calendar event.
     * POST /api/calendar/events
     */
    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', CalendarEvent::class);

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string|max:2000',
            'start_at' => 'required|date',
            'end_at' => 'nullable|date|after_or_equal:start_at',
            'all_day' => 'boolean',
            'location' => 'nullable|string|max:255',
            'category' => 'required|in:'.implode(',', CalendarEvent::CATEGORIES),
            'color' => 'nullable|string|max:7',
        ]);

        $validated['created_by'] = $request->user()->id;
        $validated['jurisdiction_id'] = $request->user()->currentTeam?->jurisdiction_id;

        $event = CalendarEvent::create($validated);

        return response()->json($event->toFullCalendarEvent(), 201);
    }

    /**
     * Update an existing calendar event.
     * PUT /api/calendar/events/{event}
     */
    public function update(Request $request, CalendarEvent $event): JsonResponse
    {
        $this->authorize('update', $event);

        $validated = $request->validate([
            'title' => 'sometimes|required|string|max:255',
            'description' => 'nullable|string|max:2000',
            'start_at' => 'sometimes|required|date',
            'end_at' => 'nullable|date|after_or_equal:start_at',
            'all_day' => 'boolean',
            'location' => 'nullable|string|max:255',
            'category' => 'sometimes|required|in:'.implode(',', CalendarEvent::CATEGORIES),
            'color' => 'nullable|string|max:7',
        ]);

        $event->update($validated);

        return response()->json($event->fresh()->toFullCalendarEvent());
    }

    /**
     * Delete a calendar event.
     * DELETE /api/calendar/events/{event}
     */
    public function destroy(CalendarEvent $event): JsonResponse
    {
        $this->authorize('delete', $event);

        $event->delete();

        return response()->json(['message' => 'Event deleted'], 200);
    }

    /**
     * List attendees and summary counts for a calendar event.
     * GET /api/calendar/events/{event}/attendees
     */
    public function attendees(CalendarEvent $event): JsonResponse
    {
        $this->authorize('view', $event);

        return response()->json($this->buildAttendeePayload($event));
    }

    /**
     * Add one or more contacts (directly, by Group, or by Organization) to an event roster.
     * POST /api/calendar/events/{event}/attendees
     */
    public function storeAttendees(Request $request, CalendarEvent $event): JsonResponse
    {
        $this->authorize('update', $event);

        $tenantId = $request->user()->currentTeam?->jurisdiction_id;
        abort_unless($tenantId, 403);

        $validated = $request->validate([
            'contact_ids' => ['nullable', 'array'],
            'contact_ids.*' => ['uuid'],
            'group_id' => [
                'nullable',
                'uuid',
                Rule::exists('groups', 'id')->where(fn ($q) => $q->where('jurisdiction_id', $tenantId)),
            ],
            'organization_id' => [
                'nullable',
                'uuid',
                Rule::exists('organizations', 'id')->where(fn ($q) => $q->where('jurisdiction_id', $tenantId)),
            ],
            'status' => ['nullable', 'string', Rule::in([
                CalendarEventAttendee::STATUS_INVITED,
                CalendarEventAttendee::STATUS_RSVP_YES,
                CalendarEventAttendee::STATUS_ATTENDED,
            ])],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $candidateIds = collect($validated['contact_ids'] ?? []);

        if (! empty($validated['group_id'])) {
            $groupContactIds = GroupMembership::query()
                ->where('group_id', $validated['group_id'])
                ->where('member_type', Contact::class)
                ->pluck('member_id');
            $candidateIds = $candidateIds->merge($groupContactIds);
        }

        if (! empty($validated['organization_id'])) {
            $orgContactIds = Contact::query()
                ->where('organization_id', $validated['organization_id'])
                ->pluck('id');
            $candidateIds = $candidateIds->merge($orgContactIds);
        }

        $contactIds = Contact::query()
            ->whereIn('id', $candidateIds->filter()->unique()->values()->all())
            ->pluck('id');

        if ($contactIds->isEmpty()) {
            return response()->json([
                'message' => 'No matching contacts found in your diocese to add.',
                ...$this->buildAttendeePayload($event),
                'added_count' => 0,
            ], 422);
        }

        $status = ! empty($validated['status']) ? $validated['status'] : CalendarEventAttendee::STATUS_INVITED;
        $checkedInAt = $status === CalendarEventAttendee::STATUS_ATTENDED ? now() : null;

        foreach ($contactIds as $contactId) {
            CalendarEventAttendee::updateOrCreate(
                [
                    'calendar_event_id' => $event->id,
                    'contact_id' => $contactId,
                ],
                [
                    'jurisdiction_id' => $event->jurisdiction_id,
                    'status' => $status,
                    'checked_in_at' => $checkedInAt,
                    ...(array_key_exists('notes', $validated) && $validated['notes'] !== null
                        ? ['notes' => $validated['notes']]
                        : []),
                ],
            );
        }

        return response()->json([
            'added_count' => $contactIds->count(),
            ...$this->buildAttendeePayload($event),
        ], 201);
    }

    /**
     * Update an attendee's status or notes.
     * PATCH /api/calendar/events/{event}/attendees/{attendee}
     */
    public function updateAttendee(Request $request, CalendarEvent $event, CalendarEventAttendee $attendee): JsonResponse
    {
        $this->authorize('update', $event);
        abort_unless($attendee->calendar_event_id === $event->id, 404);

        $validated = $request->validate([
            'status' => ['sometimes', 'string', Rule::in(CalendarEventAttendee::STATUSES)],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);

        if (array_key_exists('status', $validated)) {
            $validated['checked_in_at'] = $validated['status'] === CalendarEventAttendee::STATUS_ATTENDED
                ? ($attendee->checked_in_at ?? now())
                : null;
        }

        $attendee->update($validated);

        return response()->json([
            'attendee' => $this->serializeAttendee($attendee->fresh(['contact.organization'])),
            ...$this->buildAttendeePayload($event),
        ]);
    }

    /**
     * Bulk check-in attendees (all attendees on the event if attendee_ids is omitted).
     * POST /api/calendar/events/{event}/attendees/bulk-checkin
     */
    public function bulkCheckIn(Request $request, CalendarEvent $event): JsonResponse
    {
        $this->authorize('update', $event);

        $validated = $request->validate([
            'attendee_ids' => ['nullable', 'array'],
            'attendee_ids.*' => ['uuid'],
            'status' => ['nullable', 'string', Rule::in(CalendarEventAttendee::STATUSES)],
        ]);

        $status = ! empty($validated['status']) ? $validated['status'] : CalendarEventAttendee::STATUS_ATTENDED;
        $query = $event->attendees();

        if (! empty($validated['attendee_ids'])) {
            $query->whereIn('id', $validated['attendee_ids']);
        }

        $updated = $query->update([
            'status' => $status,
            'checked_in_at' => $status === CalendarEventAttendee::STATUS_ATTENDED ? now() : null,
            'updated_at' => now(),
        ]);

        return response()->json([
            'updated_count' => $updated,
            ...$this->buildAttendeePayload($event),
        ]);
    }

    /**
     * Remove an attendee from an event roster.
     * DELETE /api/calendar/events/{event}/attendees/{attendee}
     */
    public function destroyAttendee(CalendarEvent $event, CalendarEventAttendee $attendee): JsonResponse
    {
        $this->authorize('update', $event);
        abort_unless($attendee->calendar_event_id === $event->id, 404);

        $attendee->delete();

        return response()->json([
            'message' => 'Attendee removed',
            ...$this->buildAttendeePayload($event),
        ]);
    }

    /**
     * Export the event attendance roster as CSV.
     * GET /api/calendar/events/{event}/attendees/export
     */
    public function exportAttendees(CalendarEvent $event): StreamedResponse
    {
        $this->authorize('view', $event);

        $attendees = $event->attendees()
            ->with(['contact.organization:id,name'])
            ->get()
            ->sortBy(fn (CalendarEventAttendee $a) => mb_strtolower(($a->contact?->last_name ?? '').' '.($a->contact?->first_name ?? '')));

        $filename = Str::slug($event->title ?: 'event').'-attendance-'.now()->format('Y-m-d').'.csv';

        $rows = $attendees->map(function (CalendarEventAttendee $a) {
            $contact = $a->contact;
            $name = $contact
                ? trim(($contact->title ? "{$contact->title} " : '')."{$contact->first_name} {$contact->last_name}")
                : '';

            return [
                $name,
                $contact?->role ?? '',
                $contact?->organization?->name ?? '',
                $contact?->email ?? '',
                $contact?->phone ?? '',
                $a->status,
                $a->checked_in_at?->toIso8601String() ?? '',
                $a->notes ?? '',
            ];
        });

        return CsvExport::stream(
            $filename,
            ['Name', 'Role', 'Organization', 'Email', 'Phone', 'Status', 'Checked In At', 'Notes'],
            $rows,
        );
    }

    private function buildAttendeePayload(CalendarEvent $event): array
    {
        $attendees = $event->attendees()
            ->with(['contact:id,title,first_name,last_name,email,phone,role,organization_id', 'contact.organization:id,name'])
            ->get()
            ->sortBy(fn (CalendarEventAttendee $a) => mb_strtolower(($a->contact?->last_name ?? '').' '.($a->contact?->first_name ?? '')))
            ->values();

        return [
            'attendees' => $attendees->map(fn (CalendarEventAttendee $a) => $this->serializeAttendee($a))->values()->all(),
            'counts' => [
                'total' => $attendees->count(),
                'attended' => $attendees->where('status', CalendarEventAttendee::STATUS_ATTENDED)->count(),
                'rsvp_yes' => $attendees->where('status', CalendarEventAttendee::STATUS_RSVP_YES)->count(),
                'invited' => $attendees->where('status', CalendarEventAttendee::STATUS_INVITED)->count(),
                'absent' => $attendees->where('status', CalendarEventAttendee::STATUS_ABSENT)->count(),
            ],
        ];
    }

    private function serializeAttendee(CalendarEventAttendee $attendee): array
    {
        $contact = $attendee->contact;

        return [
            'id' => $attendee->id,
            'contact_id' => $attendee->contact_id,
            'contact_name' => $contact
                ? trim(($contact->title ? "{$contact->title} " : '')."{$contact->first_name} {$contact->last_name}")
                : 'Unknown',
            'contact_email' => $contact?->email,
            'contact_role' => $contact?->role,
            'organization_name' => $contact?->organization?->name,
            'status' => $attendee->status,
            'checked_in_at' => $attendee->checked_in_at?->toIso8601String(),
            'notes' => $attendee->notes,
        ];
    }
}
