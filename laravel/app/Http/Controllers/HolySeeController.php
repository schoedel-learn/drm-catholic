<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Jurisdiction;
use App\Models\Organization;
use App\Scopes\TenantScope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

class HolySeeController extends Controller
{
    public const GROUP_LABELS = [
        'supreme_pontiff' => 'Supreme Pontiff & Nunciature',
        'secretariat' => 'Secretariat of State',
        'dicastery' => 'Dicasteries',
        'tribunal' => 'Tribunals',
        'economic' => 'Economic Bodies',
        'office' => 'Offices',
    ];

    public function index(Request $request): Response
    {
        $holySee = Jurisdiction::query()
            ->where('type', 'holy_see')
            ->where('is_external', true)
            ->first();

        $institutions = collect();

        if ($holySee) {
            $orgs = Organization::withoutGlobalScope(TenantScope::class)
                ->where('jurisdiction_id', $holySee->id)
                ->orderBy('name')
                ->get();

            $orgIds = $orgs->pluck('id')->all();

            // Tenant-scoped correspondence counts for the current diocese only
            $activityCounts = Activity::query()
                ->where('subject_type', Organization::class)
                ->whereIn('subject_id', $orgIds)
                ->selectRaw('subject_id, COUNT(*) as cnt')
                ->groupBy('subject_id')
                ->pluck('cnt', 'subject_id');

            $groupOrder = array_flip(array_keys(self::GROUP_LABELS));

            $institutions = $orgs->map(function (Organization $org) use ($activityCounts) {
                $meta = $org->custom_data ?? [];

                return [
                    'id' => $org->id,
                    'slug' => $meta['curia_slug'] ?? null,
                    'name' => $org->name,
                    'latin_name' => $meta['latin_name'] ?? null,
                    'former_name' => $meta['former_name'] ?? null,
                    'curia_group' => $meta['curia_group'] ?? 'office',
                    'leader_title' => $meta['leader_title'] ?? null,
                    'leader_name' => $meta['leader_name'] ?? null,
                    'competence' => $meta['competence'] ?? null,
                    'website' => $org->website,
                    'phone' => $org->phone,
                    'address' => $org->address,
                    'correspondence_count' => (int) ($activityCounts[$org->id] ?? 0),
                ];
            })->sortBy([
                fn ($a, $b) => ($groupOrder[$a['curia_group']] ?? 99) <=> ($groupOrder[$b['curia_group']] ?? 99),
                fn ($a, $b) => strcmp($a['name'], $b['name']),
            ])->values();
        }

        $cardinalsPath = database_path('seeders/data/holy_see_cardinals.json');
        $cardinals = file_exists($cardinalsPath)
            ? Cache::rememberForever(
                'holy_see_cardinals:'.filemtime($cardinalsPath),
                fn () => json_decode(file_get_contents($cardinalsPath), true) ?: [],
            )
            : [];

        return Inertia::render('HolySee/Index', [
            'holySee' => $holySee ? [
                'id' => $holySee->id,
                'name' => $holySee->name,
                'bishop' => $holySee->bishop,
                'city' => $holySee->city,
                'website' => $holySee->website,
            ] : null,
            'institutions' => $institutions,
            'cardinals' => $cardinals,
            'groups' => self::GROUP_LABELS,
        ]);
    }

    public function show(Request $request, string $organizationId): Response
    {
        $holySee = Jurisdiction::query()
            ->where('type', 'holy_see')
            ->where('is_external', true)
            ->firstOrFail();

        $institution = Organization::withoutGlobalScope(TenantScope::class)
            ->where('jurisdiction_id', $holySee->id)
            ->findOrFail($organizationId);

        $meta = $institution->custom_data ?? [];
        $team = $request->user()->currentTeam;

        // Strictly tenant-scoped activities for the current diocese only
        $activities = Activity::query()
            ->where('subject_type', Organization::class)
            ->where('subject_id', $institution->id)
            ->with(['creator:id,name', 'assignee:id,name'])
            ->timelineOrder()
            ->get()
            ->map(fn (Activity $a) => $a->toTimelineArray())
            ->values();

        return Inertia::render('HolySee/Show', [
            'holySee' => [
                'id' => $holySee->id,
                'name' => $holySee->name,
                'bishop' => $holySee->bishop,
                'website' => $holySee->website,
            ],
            'institution' => [
                'id' => $institution->id,
                'slug' => $meta['curia_slug'] ?? null,
                'name' => $institution->name,
                'latin_name' => $meta['latin_name'] ?? null,
                'former_name' => $meta['former_name'] ?? null,
                'curia_group' => $meta['curia_group'] ?? 'office',
                'group_label' => self::GROUP_LABELS[$meta['curia_group'] ?? 'office'] ?? 'Curial Body',
                'leader_title' => $meta['leader_title'] ?? null,
                'leader_name' => $meta['leader_name'] ?? null,
                'competence' => $meta['competence'] ?? null,
                'website' => $institution->website,
                'phone' => $institution->phone,
                'address' => $institution->address,
            ],
            'teamMembers' => $team
                ? $team->allUsers()->map(fn ($u) => ['id' => $u->id, 'name' => $u->name])->values()->all()
                : [],
            'activities' => $activities,
            'userPermissions' => [
                'canCreate' => $team ? $request->user()->hasTeamPermission($team, 'create') : false,
                'canUpdate' => $team ? $request->user()->hasTeamPermission($team, 'update') : false,
                'canDelete' => $team ? $request->user()->hasTeamPermission($team, 'delete') : false,
            ],
        ]);
    }
}
