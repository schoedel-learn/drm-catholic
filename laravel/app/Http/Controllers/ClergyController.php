<?php

namespace App\Http\Controllers;

use App\Models\Clergy;
use App\Models\ClergyAssignment;
use App\Models\Contact;
use App\Models\EntityType;
use App\Models\Organization;
use App\Models\SavedView;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ClergyController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Clergy::class);

        $query = $this->filteredQuery($request);

        return Inertia::render('Clergy/Index', [
            'clergy' => $query->paginate(15)->withQueryString(),
            'filters' => $request->only(['search', 'status', 'ordination_type', 'organization_id', 'sort']),
            'statusOptions' => $this->statusOptions(),
            'ordinationTypeOptions' => $this->ordinationTypeOptions(),
            'organizations' => Organization::query()->orderBy('name')->get(['id', 'name']),
            'savedViews' => SavedView::query()
                ->where('entity_type', 'clergy')
                ->visibleTo($request->user())
                ->orderBy('name')
                ->get(['id', 'name', 'filters', 'is_shared', 'created_by']),
            'userPermissions' => $this->getUserPermissions($request),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $this->authorize('viewAny', Clergy::class);

        $records = $this->filteredQuery($request)->get();
        $filename = 'clergy-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($records) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Title', 'First Name', 'Last Name', 'Ordination Type', 'Status', 'Email', 'Phone', 'Current Assignment']);

            foreach ($records as $item) {
                $primaryAssignment = $item->currentAssignments->firstWhere('is_primary', true)
                    ?? $item->currentAssignments->first();
                $assignmentText = $primaryAssignment
                    ? trim(($primaryAssignment->role ?? '').($primaryAssignment->organization ? " at {$primaryAssignment->organization->name}" : ''))
                    : '';

                fputcsv($out, array_map([$this, 'sanitizeCsvCell'], [
                    $item->contact?->title ?? '',
                    $item->contact?->first_name ?? '',
                    $item->contact?->last_name ?? '',
                    $item->ordination_type ?? '',
                    $item->status ?? '',
                    $item->contact?->email ?? '',
                    $item->contact?->phone ?? '',
                    $assignmentText,
                ]));
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function filteredQuery(Request $request)
    {
        $sort = $request->input('sort', 'recent');

        $query = Clergy::query()
            ->whereHas('contact')
            ->with([
                'contact:id,first_name,last_name,title,email,phone,role',
                'currentAssignments.organization:id,name',
            ])
            ->when($request->input('search'), function ($query, $search) {
                $pattern = '%'.mb_strtolower($search).'%';
                $query->whereHas('contact', function ($contactQuery) use ($pattern) {
                    $contactQuery->where(function ($sub) use ($pattern) {
                        $sub->whereRaw('LOWER(first_name) LIKE ?', [$pattern])
                            ->orWhereRaw('LOWER(last_name) LIKE ?', [$pattern])
                            ->orWhereRaw('LOWER(COALESCE(email, \'\')) LIKE ?', [$pattern]);
                    });
                });
            })
            ->when($request->input('status'), fn ($query, $status) => $query->where('status', $status))
            ->when($request->input('ordination_type'), fn ($query, $type) => $query->where('ordination_type', $type))
            ->when($request->input('organization_id'), function ($query, $orgId) {
                $query->whereHas('currentAssignments', fn ($aq) => $aq->where('organization_id', $orgId));
            });

        if ($sort === 'name_asc' || $sort === 'name_desc') {
            $direction = $sort === 'name_desc' ? 'desc' : 'asc';
            $query->join('contacts', 'clergy.contact_id', '=', 'contacts.id')
                ->select('clergy.*')
                ->orderBy('contacts.last_name', $direction)
                ->orderBy('contacts.first_name', $direction);
        } else {
            $query->orderByDesc('clergy.created_at');
        }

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

    public function create(Request $request): Response
    {
        $this->authorize('create', Clergy::class);

        return Inertia::render('Clergy/Create', [
            'contacts' => Contact::query()
                ->doesntHave('clergy')
                ->orderBy('last_name')
                ->orderBy('first_name')
                ->get(['id', 'first_name', 'last_name', 'email']),
            'organizations' => Organization::query()
                ->orderBy('name')
                ->get(['id', 'name']),
            'statusOptions' => $this->statusOptions(),
            'ordinationTypeOptions' => $this->ordinationTypeOptions(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', Clergy::class);

        $tenantId = $request->user()->currentTeam->jurisdiction_id;

        $validated = $request->validate([
            'mode' => ['nullable', Rule::in(['new', 'existing'])],
            'contact_id' => [
                'nullable',
                'required_if:mode,existing',
                Rule::exists('contacts', 'id')->where(fn ($q) => $q->where('owner_jurisdiction_id', $tenantId)),
                Rule::unique('clergy', 'contact_id'),
            ],
            'first_name' => ['required_without:contact_id', 'nullable', 'string', 'max:255'],
            'last_name' => ['required_without:contact_id', 'nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
            'status' => ['required', Rule::in(array_column($this->statusOptions(), 'value'))],
            'ordination_type' => ['required', Rule::in(array_column($this->ordinationTypeOptions(), 'value'))],
            'ordination_date' => ['nullable', 'date'],
            'ordination_diocese' => ['nullable', 'string', 'max:255'],
            'incardination_status' => ['nullable', 'string', 'max:255'],
            'incardination_diocese' => ['nullable', 'string', 'max:255'],
            'incardination_date' => ['nullable', 'date'],
            'languages' => ['nullable', 'array'],
            'languages.*' => ['string', 'max:60'],
            'faculties' => ['nullable', 'array'],
            'bio' => ['nullable', 'string', 'max:5000'],
            'birth_date' => ['nullable', 'date'],
            'initial_organization_id' => [
                'nullable',
                Rule::exists('organizations', 'id')->where(fn ($q) => $q->where('jurisdiction_id', $tenantId)),
            ],
            'initial_assignment_role' => ['nullable', 'string', 'max:255'],
        ]);

        $clergy = DB::transaction(function () use ($validated, $tenantId) {
            $clergyEntityType = EntityType::query()
                ->where('jurisdiction_id', $tenantId)
                ->where('slug', EntityType::SLUG_CLERGY)
                ->first();

            if (! empty($validated['contact_id'])) {
                $contact = Contact::query()->findOrFail($validated['contact_id']);
                if ($clergyEntityType && ! $contact->entity_type_id) {
                    $contact->update(['entity_type_id' => $clergyEntityType->id]);
                }
            } else {
                $title = match ($validated['ordination_type']) {
                    Clergy::ORDINATION_BISHOP => 'Most Rev.',
                    Clergy::ORDINATION_PRIEST => 'Rev.',
                    default => 'Dcn.',
                };

                $contact = Contact::create([
                    'first_name' => $validated['first_name'],
                    'last_name' => $validated['last_name'],
                    'title' => $title,
                    'role' => ucfirst(str_replace('_', ' ', $validated['ordination_type'])),
                    'email' => $validated['email'] ?? null,
                    'phone' => $validated['phone'] ?? null,
                    'entity_type_id' => $clergyEntityType?->id,
                    'organization_id' => $validated['initial_organization_id'] ?? null,
                    'jurisdiction_id' => $tenantId,
                ]);
            }

            $clergy = Clergy::create([
                'contact_id' => $contact->id,
                'status' => $validated['status'],
                'ordination_type' => $validated['ordination_type'],
                'ordination_date' => $validated['ordination_date'] ?? null,
                'ordination_diocese' => $validated['ordination_diocese'] ?? null,
                'incardination_status' => $validated['incardination_status'] ?? null,
                'incardination_diocese' => $validated['incardination_diocese'] ?? null,
                'incardination_date' => $validated['incardination_date'] ?? null,
                'languages' => $validated['languages'] ?? [],
                'faculties' => $validated['faculties'] ?? [],
                'bio' => $validated['bio'] ?? null,
                'birth_date' => $validated['birth_date'] ?? null,
            ]);

            if (! empty($validated['initial_organization_id'])) {
                ClergyAssignment::create([
                    'clergy_id' => $clergy->id,
                    'organization_id' => $validated['initial_organization_id'],
                    'role' => $validated['initial_assignment_role'] ?: ClergyAssignment::ROLE_PASTOR,
                    'start_date' => now()->toDateString(),
                    'is_primary' => true,
                    'status' => ClergyAssignment::STATUS_ACTIVE,
                ]);
            }

            return $clergy;
        });

        return redirect()->route('clergy.show', $clergy)
            ->with('success', 'Clergy record created successfully.');
    }

    public function show(Request $request, Clergy $clergy): Response
    {
        $this->authorize('view', $clergy);

        $clergy->load([
            'contact.organization',
            'assignments' => fn ($q) => $q->with('organization:id,name')->orderByDesc('is_primary')->orderByDesc('start_date'),
        ]);

        return Inertia::render('Clergy/Show', [
            'clergy' => $clergy,
            'organizations' => Organization::query()->orderBy('name')->get(['id', 'name']),
            'roleOptions' => [
                ClergyAssignment::ROLE_PASTOR,
                ClergyAssignment::ROLE_PAROCHIAL_VICAR,
                ClergyAssignment::ROLE_ADMINISTRATOR,
                ClergyAssignment::ROLE_DEACON,
                ClergyAssignment::ROLE_CHAPLAIN,
                ClergyAssignment::ROLE_RECTOR,
            ],
            'activities' => $clergy->activities()
                ->with(['creator:id,name', 'assignee:id,name'])
                ->timelineOrder()
                ->get()
                ->map(fn ($a) => $a->toTimelineArray()),
            'userPermissions' => $this->getUserPermissions($request),
        ]);
    }

    public function edit(Request $request, Clergy $clergy): Response
    {
        $this->authorize('update', $clergy);

        $clergy->load('contact');

        return Inertia::render('Clergy/Edit', [
            'clergy' => $clergy,
            'statusOptions' => $this->statusOptions(),
            'ordinationTypeOptions' => $this->ordinationTypeOptions(),
        ]);
    }

    public function update(Request $request, Clergy $clergy): RedirectResponse
    {
        $this->authorize('update', $clergy);

        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
            'status' => ['required', Rule::in(array_column($this->statusOptions(), 'value'))],
            'ordination_type' => ['required', Rule::in(array_column($this->ordinationTypeOptions(), 'value'))],
            'ordination_date' => ['nullable', 'date'],
            'ordination_diocese' => ['nullable', 'string', 'max:255'],
            'incardination_status' => ['nullable', 'string', 'max:255'],
            'incardination_diocese' => ['nullable', 'string', 'max:255'],
            'incardination_date' => ['nullable', 'date'],
            'languages' => ['nullable', 'array'],
            'languages.*' => ['string', 'max:60'],
            'faculties' => ['nullable', 'array'],
            'bio' => ['nullable', 'string', 'max:5000'],
            'birth_date' => ['nullable', 'date'],
        ]);

        DB::transaction(function () use ($clergy, $validated) {
            $clergy->contact->update([
                'first_name' => $validated['first_name'],
                'last_name' => $validated['last_name'],
                'email' => $validated['email'] ?? null,
                'phone' => $validated['phone'] ?? null,
            ]);

            $clergy->update([
                'status' => $validated['status'],
                'ordination_type' => $validated['ordination_type'],
                'ordination_date' => $validated['ordination_date'] ?? null,
                'ordination_diocese' => $validated['ordination_diocese'] ?? null,
                'incardination_status' => $validated['incardination_status'] ?? null,
                'incardination_diocese' => $validated['incardination_diocese'] ?? null,
                'incardination_date' => $validated['incardination_date'] ?? null,
                'languages' => $validated['languages'] ?? [],
                'faculties' => $validated['faculties'] ?? [],
                'bio' => $validated['bio'] ?? null,
                'birth_date' => $validated['birth_date'] ?? null,
            ]);
        });

        return redirect()->route('clergy.show', $clergy)
            ->with('success', 'Clergy record updated successfully.');
    }

    public function destroy(Clergy $clergy): RedirectResponse
    {
        $this->authorize('delete', $clergy);

        $clergy->delete();

        return redirect()->route('clergy.index')
            ->with('success', 'Clergy record deleted successfully.');
    }

    public function storeAssignment(Request $request, Clergy $clergy): RedirectResponse
    {
        $this->authorize('update', $clergy);

        $tenantId = $request->user()->currentTeam->jurisdiction_id;

        $validated = $request->validate([
            'organization_id' => [
                'required',
                Rule::exists('organizations', 'id')->where(fn ($q) => $q->where('jurisdiction_id', $tenantId)),
            ],
            'role' => ['required', 'string', 'max:255'],
            'start_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'is_primary' => ['boolean'],
            'status' => ['required', Rule::in([
                ClergyAssignment::STATUS_ACTIVE,
                ClergyAssignment::STATUS_PENDING,
                ClergyAssignment::STATUS_COMPLETED,
                ClergyAssignment::STATUS_REVOKED,
            ])],
            'decree_number' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        ClergyAssignment::create([
            ...$validated,
            'clergy_id' => $clergy->id,
            'is_primary' => (bool) ($validated['is_primary'] ?? false),
        ]);

        if (! empty($validated['is_primary'])) {
            $clergy->contact->update(['organization_id' => $validated['organization_id']]);
        }

        return back()->with('success', 'Assignment added successfully.');
    }

    public function destroyAssignment(Clergy $clergy, ClergyAssignment $assignment): RedirectResponse
    {
        $this->authorize('update', $clergy);

        if ($assignment->clergy_id !== $clergy->id) {
            abort(404);
        }

        $assignment->delete();

        return back()->with('success', 'Assignment removed.');
    }

    private function statusOptions(): array
    {
        return [
            ['value' => Clergy::STATUS_ACTIVE, 'label' => 'Active'],
            ['value' => Clergy::STATUS_RETIRED, 'label' => 'Retired'],
            ['value' => Clergy::STATUS_LEAVE, 'label' => 'On Leave'],
            ['value' => Clergy::STATUS_SUSPENDED, 'label' => 'Suspended'],
            ['value' => Clergy::STATUS_DECEASED, 'label' => 'Deceased'],
        ];
    }

    private function ordinationTypeOptions(): array
    {
        return [
            ['value' => Clergy::ORDINATION_PRIEST, 'label' => 'Priest'],
            ['value' => Clergy::ORDINATION_DEACON_PERMANENT, 'label' => 'Permanent Deacon'],
            ['value' => Clergy::ORDINATION_DEACON_TRANSITIONAL, 'label' => 'Transitional Deacon'],
            ['value' => Clergy::ORDINATION_BISHOP, 'label' => 'Bishop'],
        ];
    }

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
