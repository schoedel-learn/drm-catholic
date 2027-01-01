<?php

namespace App\Http\Controllers;

use App\Models\RoleDefinition;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class RoleController extends Controller
{
    public function index(Request $request): Response
    {
        $team = $request->user()->currentTeam;
        $tenantId = $team?->jurisdiction_id;

        $sort = $request->input('sort', 'default');

        $query = RoleDefinition::query()
            ->active()
            ->forJurisdiction($tenantId)
            ->when($request->input('scope'), fn ($q, $scope) => $q->where('scope', $scope))
            ->when($request->input('category'), fn ($q, $category) => $q->where('category', $category))
            ->when($request->input('origin') === 'system', fn ($q) => $q->where('is_system', true))
            ->when($request->input('origin') === 'custom', fn ($q) => $q->where('is_system', false))
            ->when($request->input('search'), function ($q, $search) {
                $pattern = '%'.mb_strtolower($search).'%';
                $q->where(function ($sub) use ($pattern) {
                    $sub->whereRaw('LOWER(common_name) LIKE ?', [$pattern])
                        ->orWhereRaw('LOWER(slug) LIKE ?', [$pattern])
                        ->orWhereRaw('LOWER(COALESCE(parent_office, \'\')) LIKE ?', [$pattern])
                        ->orWhereRaw('LOWER(COALESCE(canonical_name, \'\')) LIKE ?', [$pattern])
                        ->orWhereRaw('LOWER(COALESCE(CAST(aliases AS TEXT), \'\')) LIKE ?', [$pattern]);
                });
            });

        match ($sort) {
            'name_asc' => $query->orderBy('common_name'),
            'name_desc' => $query->orderByDesc('common_name'),
            'category' => $query->orderBy('category')->orderBy('common_name'),
            default => $query->ordered(),
        };

        $categories = RoleDefinition::active()
            ->forJurisdiction($tenantId)
            ->whereNotNull('category')
            ->distinct()
            ->orderBy('category')
            ->pluck('category');

        $agg = RoleDefinition::active()
            ->forJurisdiction($tenantId)
            ->selectRaw(
                'COUNT(*) as total, '.
                'SUM(CASE WHEN scope = ? THEN 1 ELSE 0 END) as diocesan, '.
                'SUM(CASE WHEN scope = ? THEN 1 ELSE 0 END) as dual_org, '.
                'SUM(CASE WHEN jurisdiction_id = ? THEN 1 ELSE 0 END) as custom',
                [
                    RoleDefinition::SCOPE_DIOCESAN,
                    RoleDefinition::SCOPE_DUAL_ORG,
                    $tenantId ?? '',
                ],
            )
            ->first();

        return Inertia::render('Roles/Index', [
            'roles' => $query->get(),
            'filters' => $request->only(['search', 'scope', 'category', 'origin', 'sort']),
            'categories' => $categories,
            'categoryLabels' => RoleDefinition::CATEGORY_LABELS,
            'counts' => [
                'total' => (int) ($agg->total ?? 0),
                'diocesan' => (int) ($agg->diocesan ?? 0),
                'dual_org' => (int) ($agg->dual_org ?? 0),
                'custom' => $tenantId ? (int) ($agg->custom ?? 0) : 0,
            ],
            'userPermissions' => [
                'canCreate' => $team ? $request->user()->hasTeamPermission($team, 'create') : false,
                'canUpdate' => $team ? $request->user()->hasTeamPermission($team, 'update') : false,
                'canDelete' => $team ? $request->user()->hasTeamPermission($team, 'delete') : false,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $team = $request->user()->currentTeam;
        $tenantId = $team?->jurisdiction_id;
        abort_unless($team && $tenantId && $request->user()->hasTeamPermission($team, 'create'), 403);

        $validated = $this->validateRole($request);
        $slug = Str::slug($validated['common_name'], '_');

        abort_if(
            RoleDefinition::forJurisdiction($tenantId)->where('slug', $slug)->exists(),
            422,
            'A role with that name already exists for this jurisdiction.'
        );

        RoleDefinition::create([
            ...$validated,
            'jurisdiction_id' => $tenantId,
            'slug' => $slug,
            'is_system' => false,
            'is_active' => true,
        ]);

        return redirect()->back()->with('success', "Created custom role \"{$validated['common_name']}\".");
    }

    public function update(Request $request, RoleDefinition $role): RedirectResponse
    {
        $team = $request->user()->currentTeam;
        $tenantId = $team?->jurisdiction_id;
        abort_unless(
            $team && $tenantId && ! $role->is_system && $role->jurisdiction_id === $tenantId && $request->user()->hasTeamPermission($team, 'update'),
            403
        );

        $validated = $this->validateRole($request);
        $role->update($validated);

        return redirect()->back()->with('success', "Updated custom role \"{$role->common_name}\".");
    }

    public function destroy(Request $request, RoleDefinition $role): RedirectResponse
    {
        $team = $request->user()->currentTeam;
        $tenantId = $team?->jurisdiction_id;
        abort_unless(
            $team && $tenantId && ! $role->is_system && $role->jurisdiction_id === $tenantId && $request->user()->hasTeamPermission($team, 'delete'),
            403
        );

        $name = $role->common_name;
        $role->delete();

        return redirect()->back()->with('success', "Deleted custom role \"{$name}\".");
    }

    private function validateRole(Request $request): array
    {
        $validated = $request->validate([
            'common_name' => ['required', 'string', 'max:255'],
            'canonical_name' => ['nullable', 'string', 'max:255'],
            'canon_reference' => ['nullable', 'string', 'max:100'],
            'category' => ['required', 'in:governance,clergy_tribunal,consultative,administration,pastoral,dual_org,national_usccb,parish,school,religious_order,seminary,catholic_charities,sacred_site,university,healthcare'],
            'scope' => ['required', 'in:diocesan,dual_org'],
            'parent_office' => ['nullable', 'string', 'max:255'],
            'typical_affiliated_org' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'aliases_text' => ['nullable', 'string', 'max:1000'],
        ]);

        $aliases = collect(explode(',', (string) ($validated['aliases_text'] ?? '')))
            ->map(fn (string $a) => trim($a))
            ->filter()
            ->values()
            ->all();

        unset($validated['aliases_text']);
        $validated['aliases'] = $aliases;

        return $validated;
    }
}
