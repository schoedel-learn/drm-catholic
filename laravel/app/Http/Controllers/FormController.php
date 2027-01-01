<?php

namespace App\Http\Controllers;

use App\Models\CustomField;
use App\Models\Form;
use App\Models\FormSubmission;
use App\Models\Organization;
use App\Models\RoleDefinition;
use App\Support\CsvExport;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FormController extends Controller
{
    private const STANDARD_LABELS = [
        'first_name' => 'First Name',
        'last_name' => 'Last Name',
        'name' => 'Organization Name',
        'phone' => 'Phone Number',
        'website' => 'Website URL',
        'organization_id' => 'Parish / Organization',
        'role_definition_id' => 'Canonical Roles / Ministries',
    ];

    public function index(Request $request)
    {
        $this->authorize('viewAny', Form::class);

        $tenantId = $request->user()->currentTeam->jurisdiction_id;

        return Inertia::render('Forms/Index', [
            'forms' => Form::where('jurisdiction_id', $tenantId)
                ->withCount('submissions')
                ->orderBy('created_at', 'desc')
                ->get(),
            'userPermissions' => $this->getUserPermissions($request),
        ]);
    }

    public function create(Request $request)
    {
        $this->authorize('create', Form::class);

        $tenantId = $request->user()->currentTeam->jurisdiction_id;

        return Inertia::render('Forms/Create', [
            'customFields' => CustomField::where('jurisdiction_id', $tenantId)
                ->orderBy('entity_type')
                ->orderBy('order')
                ->get()
                ->groupBy('entity_type'),
        ]);
    }

    public function store(Request $request)
    {
        $this->authorize('create', Form::class);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'entity_type' => 'required|in:contact,organization',
            'fields' => 'required|array|min:1',
            'fields.*' => 'string',
            'expires_at' => 'nullable|date|after:now',
            'requires_review' => 'boolean',
        ]);

        $form = Form::create([
            'jurisdiction_id' => $request->user()->currentTeam->jurisdiction_id,
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'entity_type' => $validated['entity_type'],
            'fields' => $validated['fields'],
            'expires_at' => $validated['expires_at'] ?? null,
            'is_active' => true,
            'requires_review' => (bool) ($validated['requires_review'] ?? false),
        ]);

        return redirect()->route('form-builder.show', $form)
            ->with('success', 'Form created successfully!');
    }

    public function show(Request $request, Form $form)
    {
        $this->authorize('view', $form);

        $tenantId = $request->user()->currentTeam->jurisdiction_id;
        $form->load(['submissions' => fn ($q) => $q->orderByDesc('submitted_at')]);

        [$organizationNames, $roleNames] = $this->resolveLookupMaps($form, $tenantId);

        return Inertia::render('Forms/Show', [
            'form' => $form,
            'customFields' => CustomField::where('jurisdiction_id', $tenantId)
                ->where('entity_type', $form->entity_type)
                ->get()
                ->keyBy('key'),
            'organizationNames' => $organizationNames,
            'roleNames' => $roleNames,
            'pendingReviewCount' => $form->submissions
                ->where('review_status', FormSubmission::REVIEW_PENDING)
                ->count(),
            'userPermissions' => $this->getUserPermissions($request),
        ]);
    }

    public function export(Request $request, Form $form): StreamedResponse
    {
        $this->authorize('view', $form);

        $tenantId = $request->user()->currentTeam->jurisdiction_id;
        $form->load(['submissions' => fn ($q) => $q->orderByDesc('submitted_at')]);

        $customFields = CustomField::where('jurisdiction_id', $tenantId)
            ->where('entity_type', $form->entity_type)
            ->get()
            ->keyBy('key');

        [$organizationNames, $roleNames] = $this->resolveLookupMaps($form, $tenantId);

        $fieldKeys = $form->fields ?? [];
        $filename = Str::slug($form->name ?: 'form').'-submissions-'.now()->format('Y-m-d').'.csv';

        $headers = ['Submitted At', 'Submitter Name', 'Submitter Email', 'Review Status'];
        foreach ($fieldKeys as $key) {
            $headers[] = $customFields->get($key)?->label
                ?? self::STANDARD_LABELS[$key]
                ?? Str::headline($key);
        }

        $rows = $form->submissions->map(function (FormSubmission $submission) use ($fieldKeys, $organizationNames, $roleNames) {
            $data = $submission->data ?? [];
            $row = [
                $submission->submitted_at?->toIso8601String() ?? '',
                $submission->submitter_name ?? '',
                $submission->submitter_email ?? '',
                $submission->review_status ?? FormSubmission::REVIEW_APPLIED,
            ];

            foreach ($fieldKeys as $key) {
                $value = $data[$key] ?? '';
                if ($key === 'organization_id' && is_string($value) && isset($organizationNames[$value])) {
                    $value = $organizationNames[$value];
                } elseif ($key === 'role_definition_id') {
                    if (is_array($value)) {
                        $value = collect($value)->map(fn ($id) => $roleNames[$id] ?? $id)->unique()->implode(', ');
                    } elseif (is_string($value) && isset($roleNames[$value])) {
                        $value = $roleNames[$value];
                    }
                } elseif (is_array($value)) {
                    $value = implode('; ', $value);
                } elseif (is_bool($value)) {
                    $value = $value ? 'Yes' : 'No';
                }

                $row[] = (string) $value;
            }

            return $row;
        });

        return CsvExport::stream($filename, $headers, $rows);
    }

    public function destroy(Request $request, Form $form)
    {
        $this->authorize('delete', $form);

        $form->delete();

        return redirect()->route('form-builder.index')
            ->with('success', 'Form deleted successfully!');
    }

    public function toggleActive(Request $request, Form $form)
    {
        $this->authorize('update', $form);

        $form->update(['is_active' => ! $form->is_active]);

        return back()->with('success', $form->is_active ? 'Form activated!' : 'Form deactivated!');
    }

    public function toggleReview(Request $request, Form $form)
    {
        $this->authorize('update', $form);

        $form->update(['requires_review' => ! $form->requires_review]);

        return back()->with(
            'success',
            $form->requires_review
                ? 'Review-before-apply enabled! Submissions will queue in Verifications.'
                : 'Auto-apply enabled! Submissions will update records immediately.',
        );
    }

    /**
     * @return array{0: array<string, string>, 1: array<string, string>}
     */
    private function resolveLookupMaps(Form $form, string $tenantId): array
    {
        $orgIds = [];
        $roleIds = [];

        foreach ($form->submissions as $submission) {
            $data = $submission->data ?? [];
            if (! empty($data['organization_id']) && is_string($data['organization_id'])) {
                $orgIds[] = $data['organization_id'];
            }
            if (! empty($data['role_definition_id'])) {
                if (is_array($data['role_definition_id'])) {
                    foreach ($data['role_definition_id'] as $rid) {
                        if (is_string($rid)) {
                            $roleIds[] = $rid;
                        }
                    }
                } elseif (is_string($data['role_definition_id'])) {
                    $roleIds[] = $data['role_definition_id'];
                }
            }
        }

        $organizationNames = empty($orgIds)
            ? []
            : Organization::withoutGlobalScopes()
                ->where('jurisdiction_id', $tenantId)
                ->whereIn('id', array_unique($orgIds))
                ->pluck('name', 'id')
                ->all();

        $roleNames = empty($roleIds)
            ? []
            : RoleDefinition::query()
                ->forJurisdiction($tenantId)
                ->whereIn('id', array_unique($roleIds))
                ->pluck('common_name', 'id')
                ->all();

        return [$organizationNames, $roleNames];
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
