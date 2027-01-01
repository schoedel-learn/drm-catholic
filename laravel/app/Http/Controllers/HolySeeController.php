<?php

namespace App\Http\Controllers;

use App\Models\Jurisdiction;
use App\Models\Organization;
use App\Scopes\TenantScope;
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

    public function index(): Response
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

            $groupOrder = array_flip(array_keys(self::GROUP_LABELS));

            $institutions = $orgs->map(function (Organization $org) {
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
                    'last_verified_at' => $meta['last_verified_at'] ?? null,
                    'source_url' => $meta['source_url'] ?? $org->website,
                ];
            })->sortBy([
                fn ($a, $b) => ($groupOrder[$a['curia_group']] ?? 99) <=> ($groupOrder[$b['curia_group']] ?? 99),
                fn ($a, $b) => strcmp($a['name'], $b['name']),
            ])->values();
        }

        $curiaPath = database_path('seeders/data/holy_see_curia.json');
        $curiaHeader = file_exists($curiaPath)
            ? Cache::rememberForever(
                'holy_see_curia_meta:'.filemtime($curiaPath),
                function () use ($curiaPath) {
                    $decoded = json_decode(file_get_contents($curiaPath), true);

                    return is_array($decoded) && ! array_is_list($decoded)
                        ? [
                            'last_verified_at' => $decoded['last_verified_at'] ?? null,
                            'source_url' => $decoded['source_url'] ?? null,
                        ]
                        : ['last_verified_at' => null, 'source_url' => null];
                },
            )
            : ['last_verified_at' => null, 'source_url' => null];

        $verifiedDates = $institutions->pluck('last_verified_at')->filter()->sort()->values();
        $catalogMeta = [
            'last_verified_at' => $curiaHeader['last_verified_at'] ?? $verifiedDates->last(),
            'source_url' => $curiaHeader['source_url'] ?? $holySee?->website,
        ];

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
            'catalogMeta' => $catalogMeta,
        ]);
    }

    public function show(string $organizationId): Response
    {
        $holySee = Jurisdiction::query()
            ->where('type', 'holy_see')
            ->where('is_external', true)
            ->firstOrFail();

        $institution = Organization::withoutGlobalScope(TenantScope::class)
            ->where('jurisdiction_id', $holySee->id)
            ->findOrFail($organizationId);

        $meta = $institution->custom_data ?? [];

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
                'last_verified_at' => $meta['last_verified_at'] ?? null,
                'source_url' => $meta['source_url'] ?? $institution->website,
            ],
        ]);
    }
}
