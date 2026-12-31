<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\RoleDefinition;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RoleDefinitionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'scope' => ['sometimes', 'in:diocesan,dual_org'],
            'category' => ['sometimes', 'string', 'max:50'],
            'query' => ['sometimes', 'string', 'max:100'],
            'jurisdiction_id' => ['sometimes', 'uuid'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:200'],
        ]);

        $builder = RoleDefinition::query()
            ->active()
            ->forJurisdiction($validated['jurisdiction_id'] ?? null)
            ->ordered();

        if (! empty($validated['scope'])) {
            $builder->where('scope', $validated['scope']);
        }

        if (! empty($validated['category'])) {
            $builder->where('category', $validated['category']);
        }

        if (! empty($validated['query'])) {
            $term = strtolower($validated['query']);
            $builder->where(function ($q) use ($term) {
                $q->whereRaw('LOWER(common_name) LIKE ?', ['%'.$term.'%'])
                    ->orWhereRaw('LOWER(slug) LIKE ?', ['%'.$term.'%'])
                    ->orWhereRaw('LOWER(COALESCE(parent_office, \'\')) LIKE ?', ['%'.$term.'%']);
            });
        }

        $limit = $validated['limit'] ?? 150;

        $results = $builder
            ->limit($limit)
            ->get()
            ->map(fn (RoleDefinition $role) => [
                'id' => (string) $role->id,
                'slug' => $role->slug,
                'common_name' => $role->common_name,
                'canonical_name' => $role->canonical_name,
                'canon_reference' => $role->canon_reference,
                'tier' => $role->tier,
                'importance_rank' => $role->importance_rank,
                'category' => $role->category,
                'scope' => $role->scope,
                'parent_office' => $role->parent_office,
                'typical_affiliated_org' => $role->typical_affiliated_org,
                'aliases' => $role->aliases ?? [],
                'is_system' => (bool) $role->is_system,
            ])
            ->all();

        return response()->json([
            'count' => count($results),
            'results' => $results,
        ]);
    }
}
