<?php

namespace App\Http\Controllers;

use App\Models\CalendarEvent;
use App\Models\Contact;
use App\Models\ContactCertification;
use App\Models\FormationEnrollment;
use App\Models\FormationProgram;
use App\Models\FormationSession;
use App\Models\Group;
use App\Models\GroupMembership;
use App\Models\Organization;
use App\Support\CsvExport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FormationController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', FormationProgram::class);

        $tab = $request->input('tab', 'programs');
        if (! in_array($tab, ['programs', 'certifications'], true)) {
            $tab = 'programs';
        }

        $search = trim((string) $request->input('search', ''));
        $type = $request->input('type', '');
        $certStatus = $request->input('cert_status', 'all');

        $programs = FormationProgram::query()
            ->withCount(['sessions', 'enrollments', 'certifications'])
            ->when($search !== '' && $tab === 'programs', function ($q) use ($search) {
                $pattern = '%'.mb_strtolower($search).'%';
                $q->where(function ($sub) use ($pattern) {
                    $sub->whereRaw('LOWER(title) LIKE ?', [$pattern])
                        ->orWhereRaw('LOWER(COALESCE(code, \'\')) LIKE ?', [$pattern])
                        ->orWhereRaw('LOWER(COALESCE(category, \'\')) LIKE ?', [$pattern])
                        ->orWhereRaw('LOWER(COALESCE(grants_certification_name, \'\')) LIKE ?', [$pattern]);
                });
            })
            ->when($type, fn ($q) => $q->where('type', $type))
            ->orderByDesc('is_active')
            ->orderBy('title')
            ->get()
            ->map(fn (FormationProgram $p) => [
                'id' => $p->id,
                'title' => $p->title,
                'code' => $p->code,
                'type' => $p->type,
                'type_label' => $p->type_label,
                'category' => $p->category,
                'description' => $p->description,
                'credit_hours' => $p->credit_hours,
                'validity_months' => $p->validity_months,
                'grants_certification_name' => $p->grants_certification_name,
                'default_location' => $p->default_location,
                'sponsoring_office' => $p->sponsoring_office,
                'is_active' => $p->is_active,
                'sessions_count' => $p->sessions_count,
                'enrollments_count' => $p->enrollments_count,
                'certifications_count' => $p->certifications_count,
            ]);

        $today = now()->toDateString();
        $soonEnd = now()->addDays(60)->endOfDay()->toDateTimeString();

        $agg = ContactCertification::query()
            ->selectRaw(
                'COUNT(*) as total, '.
                'SUM(CASE WHEN status = ? AND (expires_at IS NULL OR expires_at >= ?) THEN 1 ELSE 0 END) as active, '.
                'SUM(CASE WHEN status = ? AND expires_at IS NOT NULL AND expires_at >= ? AND expires_at <= ? THEN 1 ELSE 0 END) as expiring_soon, '.
                'SUM(CASE WHEN status != ? AND expires_at IS NOT NULL AND expires_at < ? THEN 1 ELSE 0 END) as expired',
                [
                    ContactCertification::STATUS_ACTIVE, $today,
                    ContactCertification::STATUS_ACTIVE, $today, $soonEnd,
                    ContactCertification::STATUS_REVOKED, $today,
                ],
            )
            ->first();

        $certCounts = [
            'total' => (int) ($agg->total ?? 0),
            'active' => (int) ($agg->active ?? 0),
            'expiring_soon' => (int) ($agg->expiring_soon ?? 0),
            'expired' => (int) ($agg->expired ?? 0),
        ];

        $certQuery = $this->filteredCertificationsQuery(
            $request,
            $tab === 'certifications' ? $search : '',
            $certStatus,
        );

        $certifications = $certQuery->paginate(20)->withQueryString();
        $certifications->through(fn (ContactCertification $c) => [
            'id' => $c->id,
            'name' => $c->name,
            'category' => $c->category,
            'issuing_body' => $c->issuing_body,
            'certificate_number' => $c->certificate_number,
            'issued_at' => $c->issued_at?->toDateString(),
            'expires_at' => $c->expires_at?->toDateString(),
            'credit_hours' => $c->credit_hours,
            'status' => $c->status,
            'effective_status' => $c->effectiveStatus(),
            'contact' => $c->contact ? [
                'id' => $c->contact->id,
                'name' => trim(($c->contact->title ? "{$c->contact->title} " : '')."{$c->contact->first_name} {$c->contact->last_name}"),
                'email' => $c->contact->email,
                'organization_name' => $c->contact->organization?->name,
            ] : null,
            'program' => $c->program ? [
                'id' => $c->program->id,
                'title' => $c->program->title,
                'code' => $c->program->code,
            ] : null,
        ]);

        $typeOptions = collect(FormationProgram::TYPE_LABELS)
            ->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])
            ->values()
            ->all();

        return Inertia::render('Formation/Index', [
            'tab' => $tab,
            'programs' => $programs,
            'certifications' => $certifications,
            'certCounts' => $certCounts,
            'filters' => [
                'search' => $search,
                'type' => $type,
                'cert_status' => $certStatus,
            ],
            'typeOptions' => $typeOptions,
            'userPermissions' => $this->getUserPermissions($request),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', FormationProgram::class);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'code' => ['nullable', 'string', 'max:40'],
            'type' => ['required', 'string', Rule::in(array_keys(FormationProgram::TYPE_LABELS))],
            'category' => ['nullable', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:4000'],
            'credit_hours' => ['nullable', 'numeric', 'min:0', 'max:999'],
            'validity_months' => ['nullable', 'integer', 'min:1', 'max:240'],
            'grants_certification_name' => ['nullable', 'string', 'max:160'],
            'default_location' => ['nullable', 'string', 'max:180'],
            'sponsoring_office' => ['nullable', 'string', 'max:160'],
            'is_active' => ['boolean'],
        ]);

        $program = FormationProgram::create([
            'jurisdiction_id' => $request->user()->currentTeam->jurisdiction_id,
            ...$validated,
            'is_active' => $validated['is_active'] ?? true,
        ]);

        return redirect()->route('formation.show', $program)
            ->with('success', "Created program \"{$program->title}\".");
    }

    public function show(Request $request, FormationProgram $program): Response
    {
        $this->authorize('view', $program);

        $sessions = $program->sessions()
            ->withCount('enrollments')
            ->get()
            ->map(fn (FormationSession $s) => [
                'id' => $s->id,
                'title' => $s->title,
                'start_at' => $s->start_at?->toIso8601String(),
                'end_at' => $s->end_at?->toIso8601String(),
                'location' => $s->location,
                'instructor' => $s->instructor,
                'capacity' => $s->capacity,
                'status' => $s->status,
                'calendar_event_id' => $s->calendar_event_id,
                'enrollments_count' => $s->enrollments_count,
                'notes' => $s->notes,
            ]);

        $enrollments = $program->enrollments()
            ->with([
                'contact:id,title,first_name,last_name,email,organization_id',
                'contact.organization:id,name',
                'session:id,title,start_at',
                'certification:id,formation_enrollment_id,name,issued_at,expires_at,status',
            ])
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (FormationEnrollment $e) => [
                'id' => $e->id,
                'contact_id' => $e->contact_id,
                'contact_name' => $e->contact ? trim(($e->contact->title ? "{$e->contact->title} " : '')."{$e->contact->first_name} {$e->contact->last_name}") : 'Unknown',
                'contact_email' => $e->contact?->email,
                'organization_name' => $e->contact?->organization?->name,
                'session_id' => $e->formation_session_id,
                'session_title' => $e->session?->title,
                'status' => $e->status,
                'enrolled_at' => $e->enrolled_at?->toDateString(),
                'completed_at' => $e->completed_at?->toDateString(),
                'hours_earned' => $e->hours_earned,
                'notes' => $e->notes,
                'certification' => $e->certification ? [
                    'id' => $e->certification->id,
                    'name' => $e->certification->name,
                    'issued_at' => $e->certification->issued_at?->toDateString(),
                    'expires_at' => $e->certification->expires_at?->toDateString(),
                    'effective_status' => $e->certification->effectiveStatus(),
                ] : null,
            ]);

        $typeOptions = collect(FormationProgram::TYPE_LABELS)
            ->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])
            ->values()
            ->all();

        return Inertia::render('Formation/Show', [
            'program' => [
                'id' => $program->id,
                'title' => $program->title,
                'code' => $program->code,
                'type' => $program->type,
                'type_label' => $program->type_label,
                'category' => $program->category,
                'description' => $program->description,
                'credit_hours' => $program->credit_hours,
                'validity_months' => $program->validity_months,
                'grants_certification_name' => $program->grants_certification_name,
                'default_location' => $program->default_location,
                'sponsoring_office' => $program->sponsoring_office,
                'is_active' => $program->is_active,
            ],
            'sessions' => $sessions,
            'enrollments' => $enrollments,
            'groups' => Group::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'type']),
            'organizations' => Organization::query()->orderBy('name')->get(['id', 'name']),
            'typeOptions' => $typeOptions,
            'userPermissions' => $this->getUserPermissions($request),
        ]);
    }

    public function update(Request $request, FormationProgram $program): RedirectResponse
    {
        $this->authorize('update', $program);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'code' => ['nullable', 'string', 'max:40'],
            'type' => ['required', 'string', Rule::in(array_keys(FormationProgram::TYPE_LABELS))],
            'category' => ['nullable', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:4000'],
            'credit_hours' => ['nullable', 'numeric', 'min:0', 'max:999'],
            'validity_months' => ['nullable', 'integer', 'min:1', 'max:240'],
            'grants_certification_name' => ['nullable', 'string', 'max:160'],
            'default_location' => ['nullable', 'string', 'max:180'],
            'sponsoring_office' => ['nullable', 'string', 'max:160'],
            'is_active' => ['boolean'],
        ]);

        $program->update($validated);

        return redirect()->back()->with('success', 'Program updated.');
    }

    public function destroy(FormationProgram $program): RedirectResponse
    {
        $this->authorize('delete', $program);

        $program->delete();

        return redirect()->route('formation.index')->with('success', 'Program deleted.');
    }

    public function storeSession(Request $request, FormationProgram $program): RedirectResponse
    {
        $this->authorize('update', $program);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'start_at' => ['required', 'date'],
            'end_at' => ['nullable', 'date', 'after_or_equal:start_at'],
            'location' => ['nullable', 'string', 'max:180'],
            'instructor' => ['nullable', 'string', 'max:160'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'status' => ['nullable', 'string', Rule::in(FormationSession::STATUSES)],
            'notes' => ['nullable', 'string', 'max:2000'],
            'add_to_calendar' => ['boolean'],
        ]);

        $calendarEventId = null;
        if ($request->boolean('add_to_calendar')) {
            $event = CalendarEvent::create([
                'jurisdiction_id' => $program->jurisdiction_id,
                'title' => "{$program->title}: {$validated['title']}",
                'description' => ! empty($validated['notes']) ? $validated['notes'] : $program->description,
                'start_at' => $validated['start_at'],
                'end_at' => ! empty($validated['end_at']) ? $validated['end_at'] : null,
                'all_day' => false,
                'location' => ! empty($validated['location']) ? $validated['location'] : $program->default_location,
                'category' => 'formation',
                'created_by' => $request->user()->id,
            ]);
            $calendarEventId = $event->id;
        }

        FormationSession::create([
            'jurisdiction_id' => $program->jurisdiction_id,
            'formation_program_id' => $program->id,
            'title' => $validated['title'],
            'start_at' => $validated['start_at'],
            'end_at' => ! empty($validated['end_at']) ? $validated['end_at'] : null,
            'location' => ! empty($validated['location']) ? $validated['location'] : $program->default_location,
            'instructor' => ! empty($validated['instructor']) ? $validated['instructor'] : null,
            'capacity' => ! empty($validated['capacity']) ? $validated['capacity'] : null,
            'status' => ! empty($validated['status']) ? $validated['status'] : 'scheduled',
            'calendar_event_id' => $calendarEventId,
            'notes' => ! empty($validated['notes']) ? $validated['notes'] : null,
        ]);

        return redirect()->back()->with('success', $calendarEventId ? 'Session scheduled and added to Calendar.' : 'Session scheduled.');
    }

    public function destroySession(FormationProgram $program, FormationSession $session): RedirectResponse
    {
        $this->authorize('update', $program);
        abort_unless($session->formation_program_id === $program->id, 404);

        if ($session->calendar_event_id) {
            CalendarEvent::query()->where('id', $session->calendar_event_id)->delete();
        }
        $session->delete();

        return redirect()->back()->with('success', 'Session removed.');
    }

    public function storeEnrollment(Request $request, FormationProgram $program): RedirectResponse
    {
        $this->authorize('update', $program);

        $tenantId = $request->user()->currentTeam->jurisdiction_id;

        $validated = $request->validate([
            'contact_id' => [
                'required',
                'uuid',
                Rule::exists('contacts', 'id')->where(fn ($q) => $q->where('owner_jurisdiction_id', $tenantId)),
            ],
            'formation_session_id' => [
                'nullable',
                'uuid',
                Rule::exists('formation_sessions', 'id')->where(fn ($q) => $q->where('formation_program_id', $program->id)),
            ],
            'status' => ['nullable', 'string', Rule::in(FormationEnrollment::STATUSES)],
            'completed_at' => ['nullable', 'date'],
            'hours_earned' => ['nullable', 'numeric', 'min:0', 'max:999'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'issue_certification' => ['boolean'],
        ]);

        $status = ! empty($validated['status']) ? $validated['status'] : FormationEnrollment::STATUS_REGISTERED;
        $completedAt = $status === FormationEnrollment::STATUS_COMPLETED
            ? (! empty($validated['completed_at']) ? $validated['completed_at'] : now()->toDateString())
            : (! empty($validated['completed_at']) ? $validated['completed_at'] : null);
        $hoursEarned = array_key_exists('hours_earned', $validated) && $validated['hours_earned'] !== null && $validated['hours_earned'] !== ''
            ? $validated['hours_earned']
            : ($status === FormationEnrollment::STATUS_COMPLETED ? $program->credit_hours : null);

        $sessionId = ! empty($validated['formation_session_id']) ? $validated['formation_session_id'] : null;

        $enrollment = FormationEnrollment::updateOrCreate(
            [
                'formation_program_id' => $program->id,
                'formation_session_id' => $sessionId,
                'contact_id' => $validated['contact_id'],
            ],
            [
                'jurisdiction_id' => $program->jurisdiction_id,
                'status' => $status,
                'enrolled_at' => now()->toDateString(),
                'completed_at' => $completedAt,
                'hours_earned' => $hoursEarned,
                'notes' => ! empty($validated['notes']) ? $validated['notes'] : null,
            ],
        );

        if ($request->boolean('issue_certification') && $status === FormationEnrollment::STATUS_COMPLETED && ! $enrollment->certification()->exists()) {
            $this->issueCertificationForEnrollment($request, $program, $enrollment);
        }

        return redirect()->back()->with('success', 'Participant enrolled.');
    }

    public function bulkEnroll(Request $request, FormationProgram $program): RedirectResponse
    {
        $this->authorize('update', $program);

        $tenantId = $request->user()->currentTeam->jurisdiction_id;

        $validated = $request->validate([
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
            'contact_ids' => ['nullable', 'array'],
            'contact_ids.*' => ['uuid'],
            'formation_session_id' => [
                'nullable',
                'uuid',
                Rule::exists('formation_sessions', 'id')->where(fn ($q) => $q->where('formation_program_id', $program->id)),
            ],
            'status' => ['nullable', 'string', Rule::in(FormationEnrollment::STATUSES)],
            'issue_certification' => ['boolean'],
        ]);

        $candidateIds = collect($validated['contact_ids'] ?? []);

        if (! empty($validated['group_id'])) {
            $candidateIds = $candidateIds->merge(
                GroupMembership::query()
                    ->where('group_id', $validated['group_id'])
                    ->where('member_type', Contact::class)
                    ->pluck('member_id'),
            );
        }

        if (! empty($validated['organization_id'])) {
            $candidateIds = $candidateIds->merge(
                Contact::query()
                    ->where('organization_id', $validated['organization_id'])
                    ->pluck('id'),
            );
        }

        $contactIds = Contact::query()
            ->whereIn('id', $candidateIds->filter()->unique()->values()->all())
            ->pluck('id');

        if ($contactIds->isEmpty()) {
            return redirect()->back()->with('error', 'No matching contacts found to enroll.');
        }

        $sessionId = ! empty($validated['formation_session_id']) ? $validated['formation_session_id'] : null;
        $status = ! empty($validated['status']) ? $validated['status'] : FormationEnrollment::STATUS_REGISTERED;
        $completedAt = $status === FormationEnrollment::STATUS_COMPLETED ? now()->toDateString() : null;
        $hoursEarned = $status === FormationEnrollment::STATUS_COMPLETED ? $program->credit_hours : null;
        $issueCert = $request->boolean('issue_certification') && $status === FormationEnrollment::STATUS_COMPLETED;

        foreach ($contactIds as $contactId) {
            $enrollment = FormationEnrollment::updateOrCreate(
                [
                    'formation_program_id' => $program->id,
                    'formation_session_id' => $sessionId,
                    'contact_id' => $contactId,
                ],
                [
                    'jurisdiction_id' => $program->jurisdiction_id,
                    'status' => $status,
                    'enrolled_at' => now()->toDateString(),
                    'completed_at' => $completedAt,
                    'hours_earned' => $hoursEarned,
                ],
            );

            if ($issueCert && ! $enrollment->certification()->exists()) {
                $this->issueCertificationForEnrollment($request, $program, $enrollment);
            }
        }

        return redirect()->back()->with('success', "Enrolled {$contactIds->count()} participant(s).");
    }

    public function bulkUpdateEnrollments(Request $request, FormationProgram $program): RedirectResponse
    {
        $this->authorize('update', $program);

        $validated = $request->validate([
            'enrollment_ids' => ['required', 'array', 'min:1'],
            'enrollment_ids.*' => ['uuid'],
            'status' => ['required', 'string', Rule::in(FormationEnrollment::STATUSES)],
            'issue_certification' => ['boolean'],
        ]);

        $enrollments = $program->enrollments()
            ->whereIn('id', $validated['enrollment_ids'])
            ->get();

        if ($enrollments->isEmpty()) {
            return redirect()->back()->with('error', 'No matching enrollments found.');
        }

        $status = $validated['status'];
        $issueCert = $request->boolean('issue_certification') && $status === FormationEnrollment::STATUS_COMPLETED;
        $issuedCount = 0;

        foreach ($enrollments as $enrollment) {
            $updates = ['status' => $status];

            if ($status === FormationEnrollment::STATUS_COMPLETED) {
                if (! $enrollment->completed_at) {
                    $updates['completed_at'] = now()->toDateString();
                }
                if ($enrollment->hours_earned === null) {
                    $updates['hours_earned'] = $program->credit_hours;
                }
            }

            $enrollment->update($updates);

            if ($issueCert && ! $enrollment->certification()->exists()) {
                $this->issueCertificationForEnrollment($request, $program, $enrollment->fresh());
                $issuedCount++;
            }
        }

        $message = "Updated {$enrollments->count()} enrollment(s) to ".str_replace('_', ' ', $status).'.';
        if ($issuedCount > 0) {
            $message .= " Issued {$issuedCount} certification(s).";
        }

        return redirect()->back()->with('success', $message);
    }

    public function updateEnrollment(Request $request, FormationProgram $program, FormationEnrollment $enrollment): RedirectResponse
    {
        $this->authorize('update', $program);
        abort_unless($enrollment->formation_program_id === $program->id, 404);

        $validated = $request->validate([
            'status' => ['sometimes', 'string', Rule::in(FormationEnrollment::STATUSES)],
            'completed_at' => ['sometimes', 'nullable', 'date'],
            'hours_earned' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:999'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'issue_certification' => ['sometimes', 'boolean'],
        ]);

        $issueCert = (bool) ($validated['issue_certification'] ?? false);
        unset($validated['issue_certification']);

        if (($validated['status'] ?? $enrollment->status) === FormationEnrollment::STATUS_COMPLETED) {
            if (empty($validated['completed_at']) && ! $enrollment->completed_at) {
                $validated['completed_at'] = now()->toDateString();
            }
            if ((! array_key_exists('hours_earned', $validated) || $validated['hours_earned'] === null) && $enrollment->hours_earned === null) {
                $validated['hours_earned'] = $program->credit_hours;
            }
        }

        $enrollment->update($validated);

        if ($issueCert && ! $enrollment->certification()->exists()) {
            $this->issueCertificationForEnrollment($request, $program, $enrollment->fresh());

            return redirect()->back()->with('success', 'Marked completed and issued certification!');
        }

        return redirect()->back()->with('success', 'Enrollment updated.');
    }

    public function destroyEnrollment(FormationProgram $program, FormationEnrollment $enrollment): RedirectResponse
    {
        $this->authorize('update', $program);
        abort_unless($enrollment->formation_program_id === $program->id, 404);

        $enrollment->delete();

        return redirect()->back()->with('success', 'Enrollment removed.');
    }

    public function storeCertification(Request $request): RedirectResponse
    {
        $team = $request->user()->currentTeam;
        abort_unless($team && $request->user()->hasTeamPermission($team, 'create') && $team->jurisdiction_id, 403);
        $tenantId = $team->jurisdiction_id;

        $validated = $request->validate([
            'contact_id' => [
                'required',
                'uuid',
                Rule::exists('contacts', 'id')->where(fn ($q) => $q->where('owner_jurisdiction_id', $tenantId)),
            ],
            'formation_program_id' => [
                'nullable',
                'uuid',
                Rule::exists('formation_programs', 'id')->where(fn ($q) => $q->where('jurisdiction_id', $tenantId)),
            ],
            'name' => ['required', 'string', 'max:180'],
            'category' => ['nullable', 'string', 'max:80'],
            'issuing_body' => ['nullable', 'string', 'max:160'],
            'certificate_number' => ['nullable', 'string', 'max:80'],
            'issued_at' => ['required', 'date'],
            'expires_at' => ['nullable', 'date', 'after_or_equal:issued_at'],
            'credit_hours' => ['nullable', 'numeric', 'min:0', 'max:999'],
            'status' => ['nullable', 'string', Rule::in(ContactCertification::STATUSES)],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $program = ! empty($validated['formation_program_id'])
            ? FormationProgram::query()->find($validated['formation_program_id'])
            : null;

        $expiresAt = ! empty($validated['expires_at'])
            ? $validated['expires_at']
            : ($program?->validity_months
                ? Carbon::parse($validated['issued_at'])->addMonths($program->validity_months)->toDateString()
                : null);

        ContactCertification::create([
            'jurisdiction_id' => $tenantId,
            'contact_id' => $validated['contact_id'],
            'formation_program_id' => $program?->id,
            'name' => $validated['name'],
            'category' => ! empty($validated['category']) ? $validated['category'] : $program?->category,
            'issuing_body' => ! empty($validated['issuing_body']) ? $validated['issuing_body'] : ($program?->sponsoring_office ?: $team->jurisdiction?->name),
            'certificate_number' => ! empty($validated['certificate_number']) ? $validated['certificate_number'] : null,
            'issued_at' => $validated['issued_at'],
            'expires_at' => $expiresAt,
            'credit_hours' => array_key_exists('credit_hours', $validated) && $validated['credit_hours'] !== null && $validated['credit_hours'] !== ''
                ? $validated['credit_hours']
                : $program?->credit_hours,
            'status' => ! empty($validated['status']) ? $validated['status'] : ContactCertification::STATUS_ACTIVE,
            'issued_by' => $request->user()->id,
            'notes' => ! empty($validated['notes']) ? $validated['notes'] : null,
        ]);

        return redirect()->back()->with('success', "Issued certification \"{$validated['name']}\".");
    }

    public function updateCertification(Request $request, ContactCertification $certification): RedirectResponse
    {
        $team = $request->user()->currentTeam;
        abort_unless($team && $request->user()->hasTeamPermission($team, 'update'), 403);
        abort_unless($certification->jurisdiction_id === $team->jurisdiction_id, 404);

        $validated = $request->validate([
            'status' => ['sometimes', 'string', Rule::in(ContactCertification::STATUSES)],
            'expires_at' => ['sometimes', 'nullable', 'date'],
            'certificate_number' => ['sometimes', 'nullable', 'string', 'max:80'],
            'credit_hours' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:999'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);

        $certification->update($validated);

        return redirect()->back()->with('success', 'Certification updated.');
    }

    public function destroyCertification(Request $request, ContactCertification $certification): RedirectResponse
    {
        $team = $request->user()->currentTeam;
        abort_unless($team && $request->user()->hasTeamPermission($team, 'delete'), 403);
        abort_unless($certification->jurisdiction_id === $team->jurisdiction_id, 404);

        $certification->delete();

        return redirect()->back()->with('success', 'Certification deleted.');
    }

    public function exportProgram(FormationProgram $program): StreamedResponse
    {
        $this->authorize('view', $program);

        $enrollments = $program->enrollments()
            ->with(['contact.organization', 'session', 'certification'])
            ->orderByDesc('created_at')
            ->get();

        $filename = Str::slug($program->title ?: 'program').'-participants-'.now()->format('Y-m-d').'.csv';

        $rows = $enrollments->map(function (FormationEnrollment $e) {
            $contactName = $e->contact
                ? trim(($e->contact->title ? "{$e->contact->title} " : '')."{$e->contact->first_name} {$e->contact->last_name}")
                : '';

            return [
                $contactName,
                $e->contact?->email ?? '',
                $e->contact?->organization?->name ?? '',
                $e->session?->title ?? '',
                $e->status,
                $e->completed_at?->toDateString() ?? '',
                $e->hours_earned ?? '',
                $e->certification?->issued_at?->toDateString() ?? '',
                $e->certification?->expires_at?->toDateString() ?? '',
            ];
        });

        return CsvExport::stream(
            $filename,
            ['Participant', 'Email', 'Organization', 'Session', 'Status', 'Completed Date', 'Credit Hours', 'Certification Issued', 'Cert Expires'],
            $rows,
        );
    }

    public function exportCertifications(Request $request): StreamedResponse
    {
        $this->authorize('viewAny', FormationProgram::class);

        $search = trim((string) $request->input('search', ''));
        $certStatus = (string) $request->input('cert_status', 'all');

        $certifications = $this->filteredCertificationsQuery($request, $search, $certStatus)->get();

        $filename = 'certifications-'.now()->format('Y-m-d').'.csv';

        $rows = $certifications->map(function (ContactCertification $c) {
            $contactName = $c->contact
                ? trim(($c->contact->title ? "{$c->contact->title} " : '')."{$c->contact->first_name} {$c->contact->last_name}")
                : '';

            return [
                $contactName,
                $c->contact?->email ?? '',
                $c->contact?->organization?->name ?? '',
                $c->name,
                $c->program?->title ?? '',
                $c->certificate_number ?? '',
                $c->issued_at?->toDateString() ?? '',
                $c->expires_at?->toDateString() ?? '',
                $c->credit_hours ?? '',
                $c->effectiveStatus(),
            ];
        });

        return CsvExport::stream(
            $filename,
            ['Contact', 'Email', 'Organization', 'Certification', 'Program', 'Certificate #', 'Issued Date', 'Expiration Date', 'Credit Hours', 'Status'],
            $rows,
        );
    }

    private function filteredCertificationsQuery(Request $request, string $search, string $certStatus)
    {
        return ContactCertification::query()
            ->with([
                'contact:id,title,first_name,last_name,email,organization_id',
                'contact.organization:id,name',
                'program:id,title,code',
            ])
            ->when($search !== '', function ($q) use ($search) {
                $pattern = '%'.mb_strtolower($search).'%';
                $q->where(function ($sub) use ($pattern) {
                    $sub->whereRaw('LOWER(name) LIKE ?', [$pattern])
                        ->orWhereRaw('LOWER(COALESCE(certificate_number, \'\')) LIKE ?', [$pattern])
                        ->orWhereRaw('LOWER(COALESCE(category, \'\')) LIKE ?', [$pattern])
                        ->orWhereHas('contact', function ($cq) use ($pattern) {
                            $cq->whereRaw('LOWER(first_name) LIKE ?', [$pattern])
                                ->orWhereRaw('LOWER(last_name) LIKE ?', [$pattern])
                                ->orWhereRaw('LOWER(COALESCE(email, \'\')) LIKE ?', [$pattern]);
                        });
                });
            })
            ->when($certStatus && $certStatus !== 'all', function ($q) use ($certStatus) {
                $today = now()->toDateString();
                $soon = now()->addDays(60)->toDateString();

                match ($certStatus) {
                    'active' => $q->where('status', ContactCertification::STATUS_ACTIVE)
                        ->where(fn ($sub) => $sub->whereNull('expires_at')->orWhereDate('expires_at', '>=', $today)),
                    'expiring_soon' => $q->where('status', ContactCertification::STATUS_ACTIVE)
                        ->whereNotNull('expires_at')
                        ->whereDate('expires_at', '>=', $today)
                        ->whereDate('expires_at', '<=', $soon),
                    'expired' => $q->where('status', '!=', ContactCertification::STATUS_REVOKED)
                        ->whereNotNull('expires_at')
                        ->whereDate('expires_at', '<', $today),
                    'pending_renewal' => $q->where('status', ContactCertification::STATUS_PENDING_RENEWAL),
                    'revoked' => $q->where('status', ContactCertification::STATUS_REVOKED),
                    default => null,
                };
            })
            ->orderByRaw('CASE WHEN expires_at IS NULL THEN 1 ELSE 0 END')
            ->orderBy('expires_at')
            ->orderByDesc('issued_at');
    }

    private function issueCertificationForEnrollment(Request $request, FormationProgram $program, FormationEnrollment $enrollment): ContactCertification
    {
        $issuedAt = $enrollment->completed_at ?? now();
        $expiresAt = $program->validity_months
            ? Carbon::parse($issuedAt)->addMonths($program->validity_months)->toDateString()
            : null;

        return ContactCertification::create([
            'jurisdiction_id' => $program->jurisdiction_id,
            'contact_id' => $enrollment->contact_id,
            'formation_program_id' => $program->id,
            'formation_enrollment_id' => $enrollment->id,
            'name' => $program->grants_certification_name ?: $program->title,
            'category' => $program->category,
            'issuing_body' => $program->sponsoring_office ?: $request->user()->currentTeam?->jurisdiction?->name,
            'issued_at' => Carbon::parse($issuedAt)->toDateString(),
            'expires_at' => $expiresAt,
            'credit_hours' => $enrollment->hours_earned ?? $program->credit_hours,
            'status' => ContactCertification::STATUS_ACTIVE,
            'issued_by' => $request->user()->id,
        ]);
    }

    private function getUserPermissions(Request $request): array
    {
        $team = $request->user()->currentTeam;

        return [
            'canCreate' => $team ? $request->user()->hasTeamPermission($team, 'create') : false,
            'canUpdate' => $team ? $request->user()->hasTeamPermission($team, 'update') : false,
            'canDelete' => $team ? $request->user()->hasTeamPermission($team, 'delete') : false,
        ];
    }
}
