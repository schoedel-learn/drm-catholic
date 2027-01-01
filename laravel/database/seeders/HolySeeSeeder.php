<?php

namespace Database\Seeders;

use App\Models\EntityType;
use App\Models\Jurisdiction;
use App\Models\Organization;
use App\Scopes\TenantScope;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class HolySeeSeeder extends Seeder
{
    /**
     * Seed the locked external Holy See jurisdiction and all Roman Curia / Nunciature institutions.
     *
     * Matches records by stable `curia_slug` (falling back to `name` for legacy rows) so renames
     * update in place, derives the Supreme Pontiff from the JSON catalog, and prunes stale entries.
     */
    public function run(): void
    {
        $path = database_path('seeders/data/holy_see_curia.json');

        if (! file_exists($path)) {
            $this->command?->error("Holy See curia file not found at {$path}");

            return;
        }

        $decoded = json_decode(file_get_contents($path), true);

        if (! is_array($decoded)) {
            throw new RuntimeException("Invalid JSON in {$path}");
        }

        $catalogLastVerifiedAt = null;
        $catalogSourceUrl = null;

        if (array_key_exists('institutions', $decoded) && is_array($decoded['institutions'])) {
            $institutions = $decoded['institutions'];
            $catalogLastVerifiedAt = $decoded['last_verified_at'] ?? null;
            $catalogSourceUrl = $decoded['source_url'] ?? null;
        } elseif (array_is_list($decoded)) {
            $institutions = $decoded;
        } else {
            throw new RuntimeException("Invalid Roman Curia catalog format in {$path}");
        }

        if ($institutions === []) {
            throw new RuntimeException("Roman Curia catalog in {$path} is empty; aborting sync to prevent pruning.");
        }

        $seenSlugs = [];
        $supremePontiffName = null;
        $supremePontiffWebsite = null;

        foreach ($institutions as $index => $item) {
            $slug = trim((string) ($item['slug'] ?? ''));
            $name = trim((string) ($item['name'] ?? ''));

            if ($slug === '' || $name === '') {
                throw new RuntimeException("Roman Curia entry at index {$index} is missing a required slug or name.");
            }

            if (isset($seenSlugs[$slug])) {
                throw new RuntimeException("Duplicate Roman Curia slug '{$slug}' in {$path}.");
            }

            $seenSlugs[$slug] = true;

            if ($slug === 'office_of_the_supreme_pontiff') {
                $supremePontiffName = $item['leader_name'] ?? null;
                $supremePontiffWebsite = $item['website'] ?? null;
            }
        }

        [$count, $pruned] = DB::transaction(function () use (
            $institutions,
            $catalogLastVerifiedAt,
            $catalogSourceUrl,
            $supremePontiffName,
            $supremePontiffWebsite,
        ): array {
            $holySee = Jurisdiction::query()->updateOrCreate(
                ['name' => 'The Holy See (Apostolic See)', 'type' => 'holy_see'],
                [
                    'province' => 'Universal Church',
                    'region' => 'Holy See',
                    'city' => 'Vatican City',
                    'state' => 'VA',
                    'bishop' => $supremePontiffName,
                    'website' => $supremePontiffWebsite ?? 'https://www.vatican.va',
                    'is_external' => true,
                    'locked' => true,
                ]
            );

            EntityType::seedDefaults($holySee);

            $entityTypes = EntityType::withoutGlobalScope(TenantScope::class)
                ->where('jurisdiction_id', $holySee->id)
                ->pluck('id', 'slug');

            $existing = Organization::withoutGlobalScope(TenantScope::class)
                ->where('jurisdiction_id', $holySee->id)
                ->get();

            $existingBySlug = [];
            $existingByName = [];

            foreach ($existing as $org) {
                $existingSlug = $org->custom_data['curia_slug'] ?? null;
                if (is_string($existingSlug) && $existingSlug !== '') {
                    $existingBySlug[$existingSlug] = $org;
                }
                $existingByName[$org->name] = $org;
            }

            $keptIds = [];

            foreach ($institutions as $item) {
                $slug = trim((string) $item['slug']);
                $name = trim((string) $item['name']);
                $typeSlug = match ($item['curia_group'] ?? 'office') {
                    'secretariat', 'dicastery' => EntityType::SLUG_SECRETARIAT,
                    'economic' => EntityType::SLUG_COUNCIL,
                    default => EntityType::SLUG_OFFICE,
                };

                $attributes = [
                    'jurisdiction_id' => $holySee->id,
                    'name' => $name,
                    'entity_type_id' => $entityTypes[$typeSlug] ?? $entityTypes[EntityType::SLUG_OFFICE] ?? null,
                    'website' => $item['website'] ?? null,
                    'phone' => $item['phone'] ?? null,
                    'address' => $item['address'] ?? null,
                    'custom_data' => [
                        'curia_slug' => $slug,
                        'curia_group' => $item['curia_group'] ?? 'office',
                        'latin_name' => $item['latin_name'] ?? null,
                        'former_name' => $item['former_name'] ?? null,
                        'leader_title' => $item['leader_title'] ?? null,
                        'leader_name' => $item['leader_name'] ?? null,
                        'competence' => $item['competence'] ?? null,
                        'last_verified_at' => $item['last_verified_at'] ?? $catalogLastVerifiedAt,
                        'source_url' => $item['source_url'] ?? $catalogSourceUrl ?? ($item['website'] ?? null),
                    ],
                ];

                $org = $existingBySlug[$slug] ?? null;

                if (! $org) {
                    $candidate = $existingByName[$name] ?? null;
                    if ($candidate && ! in_array($candidate->id, $keptIds, true)) {
                        $org = $candidate;
                    }
                }

                if ($org) {
                    $org->fill($attributes)->save();
                } else {
                    $org = Organization::withoutGlobalScope(TenantScope::class)->create($attributes);
                }

                $keptIds[] = $org->id;
            }

            $pruned = Organization::withoutGlobalScope(TenantScope::class)
                ->where('jurisdiction_id', $holySee->id)
                ->whereNotIn('id', $keptIds)
                ->delete();

            return [count($keptIds), $pruned];
        });

        $this->command?->info(
            "Synced Holy See jurisdiction and {$count} Roman Curia / Nunciature institutions (pruned {$pruned} stale)."
        );
    }
}
