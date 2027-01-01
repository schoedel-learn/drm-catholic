<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Contact;
use App\Models\ContactPosition;
use App\Models\CustomField;
use App\Models\Group;
use App\Models\GroupMembership;
use App\Models\Organization;
use App\Models\RoleDefinition;
use App\Models\SavedView;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ContactController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $this->authorize('viewAny', Contact::class);

        $query = $this->filteredQuery($request);

        return Inertia::render('Contacts/Index', [
            'contacts' => $query->paginate(15)->withQueryString(),
            'filters' => $request->only(['search', 'organization_id', 'type', 'has_contact', 'group_id', 'sort']),
            'organizations' => Organization::query()->orderBy('name')->get(['id', 'name']),
            'groups' => Group::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'type']),
            'savedViews' => SavedView::query()
                ->where('entity_type', 'contact')
                ->visibleTo($request->user())
                ->orderBy('name')
                ->get(['id', 'name', 'filters', 'is_shared', 'created_by']),
            'userPermissions' => $this->getUserPermissions($request),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $this->authorize('viewAny', Contact::class);

        $contacts = $this->filteredQuery($request)->get();
        $filename = 'contacts-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($contacts) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Title', 'First Name', 'Last Name', 'Role', 'Organization', 'Email', 'Phone', 'Type']);

            foreach ($contacts as $contact) {
                fputcsv($out, array_map([$this, 'sanitizeCsvCell'], [
                    $contact->title ?? '',
                    $contact->first_name ?? '',
                    $contact->last_name ?? '',
                    $contact->role ?? '',
                    $contact->organization?->name ?? '',
                    $contact->email ?? '',
                    $contact->phone ?? '',
                    $contact->clergy ? 'Clergy' : 'Laity',
                ]));
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function bulkAction(Request $request): RedirectResponse
    {
        $team = $request->user()->currentTeam;
        abort_unless($team && $request->user()->hasTeamPermission($team, 'update') && $team->jurisdiction_id, 403);

        $tenantId = $team->jurisdiction_id;

        $validated = $request->validate([
            'action' => ['required', Rule::in(['add_to_group', 'log_activity'])],
            'contact_ids' => ['required', 'array', 'min:1', 'max:500'],
            'contact_ids.*' => ['uuid'],
            'group_id' => [
                'nullable',
                'required_if:action,add_to_group',
                Rule::exists('groups', 'id')->where(fn ($q) => $q->where('jurisdiction_id', $tenantId)),
            ],
            'member_role' => ['nullable', 'string', 'max:120'],
            'activity_type' => ['nullable', 'required_if:action,log_activity', Rule::in(Activity::TYPES)],
            'title' => ['nullable', 'string', 'max:255'],
            'body' => ['nullable', 'required_if:action,log_activity', 'string', 'max:10000'],
        ]);

        $contacts = Contact::query()
            ->whereIn('id', $validated['contact_ids'])
            ->get(['id']);

        if ($contacts->isEmpty()) {
            return redirect()->back()->with('error', 'No matching contacts found in your diocese.');
        }

        if ($validated['action'] === 'add_to_group') {
            $group = Group::query()->findOrFail($validated['group_id']);
            foreach ($contacts as $contact) {
                GroupMembership::updateOrCreate(
                    [
                        'group_id' => $group->id,
                        'member_type' => Contact::class,
                        'member_id' => $contact->id,
                    ],
                    [
                        'role' => ! empty($validated['member_role']) ? $validated['member_role'] : null,
                    ],
                );
            }

            return redirect()->back()->with('success', "Added {$contacts->count()} contact(s) to {$group->name}.");
        }

        foreach ($contacts as $contact) {
            Activity::create([
                'subject_type' => Contact::class,
                'subject_id' => $contact->id,
                'type' => $validated['activity_type'],
                'title' => ! empty($validated['title']) ? $validated['title'] : null,
                'body' => $validated['body'],
                'occurred_at' => now(),
                'created_by' => $request->user()->id,
            ]);
        }

        return redirect()->back()->with('success', "Logged activity on {$contacts->count()} contact(s).");
    }

    private function filteredQuery(Request $request)
    {
        $sort = $request->input('sort', 'name_asc');

        $query = Contact::query()
            ->with(['organization:id,name', 'clergy:id,contact_id,ordination_type,status'])
            ->when($request->input('search'), function ($query, $search) {
                $pattern = '%'.mb_strtolower($search).'%';
                $query->where(function ($subQuery) use ($pattern) {
                    $subQuery->whereRaw('LOWER(first_name) LIKE ?', [$pattern])
                        ->orWhereRaw('LOWER(last_name) LIKE ?', [$pattern])
                        ->orWhereRaw('LOWER(COALESCE(email, \'\')) LIKE ?', [$pattern])
                        ->orWhereRaw('LOWER(COALESCE(role, \'\')) LIKE ?', [$pattern])
                        ->orWhereHas('organization', fn ($oq) => $oq->whereRaw('LOWER(name) LIKE ?', [$pattern]));
                });
            })
            ->when($request->input('organization_id'), fn ($query, $orgId) => $query->where('organization_id', $orgId))
            ->when($request->input('group_id'), function ($query, $groupId) {
                $query->whereHas('groupMemberships', fn ($gq) => $gq->where('group_id', $groupId));
            })
            ->when($request->input('type') === 'clergy', fn ($query) => $query->whereHas('clergy'))
            ->when($request->input('type') === 'laity', fn ($query) => $query->doesntHave('clergy'))
            ->when($request->input('has_contact'), function ($query, $hasContact) {
                if ($hasContact === 'email') {
                    $query->whereNotNull('email')->where('email', '!=', '');
                } elseif ($hasContact === 'phone') {
                    $query->whereNotNull('phone')->where('phone', '!=', '');
                } elseif ($hasContact === 'both') {
                    $query->whereNotNull('email')->where('email', '!=', '')
                        ->whereNotNull('phone')->where('phone', '!=', '');
                }
            });

        match ($sort) {
            'name_desc' => $query->orderByDesc('last_name')->orderByDesc('first_name'),
            'recent' => $query->orderByDesc('created_at'),
            default => $query->orderBy('last_name')->orderBy('first_name'),
        };

        return $query;
    }

    private function sanitizeCsvCell(mixed $value): string
    {
        $str = (string) $value;
        if ($str === '') {
            return '';
        }

        $first = $str[0];
        if (in_array($first, ['=', '@', "\t", "\r"], true)) {
            return "'{$str}";
        }

        if (in_array($first, ['+', '-'], true) && ! preg_match('/^[\+\-]\d[\d\s\-\(\)\.]+$/', $str)) {
            return "'{$str}";
        }

        return $str;
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(Request $request)
    {
        $this->authorize('create', Contact::class);

        $tenantId = $request->user()->currentTeam->jurisdiction_id;

        return Inertia::render('Contacts/Create', [
            'customFields' => CustomField::where('jurisdiction_id', $tenantId)
                ->where('entity_type', 'contact')
                ->orderBy('order')
                ->get(),
            'organizations' => Organization::query()
                ->orderBy('name')
                ->get(['id', 'name']),
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $this->authorize('create', Contact::class);

        $tenantId = $request->user()->currentTeam->jurisdiction_id;

        $validated = $request->validate([
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'email' => 'nullable|email|max:255',
            'secondary_email' => 'nullable|email|max:255',
            'phone' => 'nullable|string|max:40',
            'secondary_phone' => 'nullable|string|max:40',
            'title' => 'nullable|string|max:255',
            'role' => 'nullable|string|max:255',
            'organization_id' => [
                'nullable',
                Rule::exists('organizations', 'id')->where(fn ($query) => $query->where('jurisdiction_id', $tenantId)),
            ],
            'notes' => 'nullable|string|max:5000',
            'custom_data' => 'nullable|array',
        ]);

        $validated['role'] = $validated['role'] ?: 'Contact';

        Contact::create($validated);

        return redirect()->route('contacts.index')
            ->with('success', 'Contact created successfully.');
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, Contact $contact)
    {
        $this->authorize('view', $contact);

        $tenantId = $request->user()->currentTeam->jurisdiction_id;

        $contact->load([
            'organization.entityType',
            'entityType',
            'clergy.assignments.organization',
            'positions.organization',
            'positions.roleDefinition',
            'groupMemberships.group',
        ]);

        return Inertia::render('Contacts/Show', [
            'contact' => $contact,
            'customFields' => CustomField::where('jurisdiction_id', $tenantId)
                ->where('entity_type', 'contact')
                ->orderBy('order')
                ->get(),
            'organizations' => Organization::query()
                ->orderBy('name')
                ->get(['id', 'name']),
            'roleDefinitions' => RoleDefinition::active()
                ->forJurisdiction($tenantId)
                ->ordered()
                ->get(['id', 'slug', 'common_name', 'scope', 'parent_office']),
            'groupMemberships' => $contact->groupMemberships
                ->filter(fn ($m) => $m->group !== null)
                ->map(fn ($m) => [
                    'id' => $m->id,
                    'group_id' => $m->group->id,
                    'group_name' => $m->group->name,
                    'group_type_label' => $m->group->type_label,
                    'role' => $m->role,
                    'start_date' => $m->start_date?->toDateString(),
                    'end_date' => $m->end_date?->toDateString(),
                    'is_expired' => $m->isExpired(),
                ])->values(),
            'availableGroups' => Group::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'type']),
            'activities' => $contact->activities()
                ->with(['creator:id,name', 'assignee:id,name'])
                ->timelineOrder()
                ->get()
                ->map(fn ($a) => $a->toTimelineArray()),
            'userPermissions' => $this->getUserPermissions($request),
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Request $request, Contact $contact)
    {
        $this->authorize('update', $contact);

        $tenantId = $request->user()->currentTeam->jurisdiction_id;

        return Inertia::render('Contacts/Edit', [
            'contact' => $contact,
            'customFields' => CustomField::where('jurisdiction_id', $tenantId)
                ->where('entity_type', 'contact')
                ->orderBy('order')
                ->get(),
            'organizations' => Organization::query()
                ->orderBy('name')
                ->get(['id', 'name']),
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Contact $contact)
    {
        $this->authorize('update', $contact);

        $tenantId = $request->user()->currentTeam->jurisdiction_id;

        $validated = $request->validate([
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'email' => 'nullable|email|max:255',
            'secondary_email' => 'nullable|email|max:255',
            'phone' => 'nullable|string|max:40',
            'secondary_phone' => 'nullable|string|max:40',
            'title' => 'nullable|string|max:255',
            'role' => 'nullable|string|max:255',
            'organization_id' => [
                'nullable',
                Rule::exists('organizations', 'id')->where(fn ($query) => $query->where('jurisdiction_id', $tenantId)),
            ],
            'notes' => 'nullable|string|max:5000',
            'custom_data' => 'nullable|array',
        ]);

        $validated['role'] = $validated['role'] ?: 'Contact';

        $contact->update($validated);

        return redirect()->route('contacts.show', $contact)
            ->with('success', 'Contact updated successfully.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Contact $contact)
    {
        $this->authorize('delete', $contact);

        $contact->delete();

        return redirect()->route('contacts.index')
            ->with('success', 'Contact deleted successfully.');
    }

    /**
     * Assign a position (curial, stacked, or dual-org) to a contact.
     */
    public function storePosition(Request $request, Contact $contact)
    {
        $this->authorize('update', $contact);

        $tenantId = $request->user()->currentTeam->jurisdiction_id;

        $validated = $request->validate([
            'organization_id' => [
                'required',
                Rule::exists('organizations', 'id')->where(fn ($query) => $query->where('jurisdiction_id', $tenantId)),
            ],
            'role_definition_id' => ['nullable', 'uuid', 'exists:role_definitions,id'],
            'local_title' => ['nullable', 'string', 'max:255'],
            'start_date' => ['nullable', 'date'],
            'is_primary' => ['sometimes', 'boolean'],
            'is_liaison' => ['sometimes', 'boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $contact->positions()->create([
            'organization_id' => $validated['organization_id'],
            'role_definition_id' => $validated['role_definition_id'] ?? null,
            'local_title' => $validated['local_title'] ?? null,
            'start_date' => $validated['start_date'] ?? null,
            'is_primary' => (bool) ($validated['is_primary'] ?? false),
            'is_liaison' => (bool) ($validated['is_liaison'] ?? false),
            'status' => ContactPosition::STATUS_ACTIVE,
            'notes' => $validated['notes'] ?? null,
        ]);

        return redirect()->back()->with('success', 'Position added.');
    }

    /**
     * Remove a position from a contact.
     */
    public function destroyPosition(Contact $contact, ContactPosition $position)
    {
        $this->authorize('update', $contact);

        abort_unless($position->contact_id === $contact->id, 404);

        $position->delete();

        return redirect()->back()->with('success', 'Position removed.');
    }

    /**
     * Get user permissions for frontend.
     */
    private function getUserPermissions(Request $request): array
    {
        $team = $request->user()->currentTeam;

        return [
            'canCreate' => $request->user()->hasTeamPermission($team, 'create'),
            'canUpdate' => $request->user()->hasTeamPermission($team, 'update'),
            'canDelete' => $request->user()->hasTeamPermission($team, 'delete'),
        ];
    }
}
