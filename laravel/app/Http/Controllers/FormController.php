<?php

namespace App\Http\Controllers;

use App\Models\CustomField;
use App\Models\Form;
use Illuminate\Http\Request;
use Inertia\Inertia;

class FormController extends Controller
{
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
        ]);

        $form = Form::create([
            'jurisdiction_id' => $request->user()->currentTeam->jurisdiction_id,
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'entity_type' => $validated['entity_type'],
            'fields' => $validated['fields'],
            'expires_at' => $validated['expires_at'] ?? null,
            'is_active' => true,
        ]);

        return redirect()->route('form-builder.show', $form)
            ->with('success', 'Form created successfully!');
    }

    public function show(Request $request, Form $form)
    {
        $this->authorize('view', $form);

        $tenantId = $request->user()->currentTeam->jurisdiction_id;

        return Inertia::render('Forms/Show', [
            'form' => $form->load(['submissions' => fn ($q) => $q->orderByDesc('submitted_at')]),
            'customFields' => CustomField::where('jurisdiction_id', $tenantId)
                ->where('entity_type', $form->entity_type)
                ->get()
                ->keyBy('key'),
            'userPermissions' => $this->getUserPermissions($request),
        ]);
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
