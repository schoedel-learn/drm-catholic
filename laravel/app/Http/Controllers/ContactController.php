<?php

namespace App\Http\Controllers;

use App\Models\Contact;
use App\Models\ContactPosition;
use App\Models\CustomField;
use App\Models\Organization;
use App\Models\RoleDefinition;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class ContactController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $this->authorize('viewAny', Contact::class);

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

        return Inertia::render('Contacts/Index', [
            'contacts' => $query->paginate(15)->withQueryString(),
            'filters' => $request->only(['search', 'organization_id', 'type', 'has_contact', 'sort']),
            'organizations' => Organization::query()->orderBy('name')->get(['id', 'name']),
            'userPermissions' => $this->getUserPermissions($request),
        ]);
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
