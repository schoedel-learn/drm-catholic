<?php

namespace Database\Seeders;

use App\Models\EntityType;
use App\Models\Jurisdiction;
use App\Models\Organization;
use App\Scopes\TenantScope;
use Illuminate\Database\Seeder;

class HolySeeSeeder extends Seeder
{
    /**
     * Seed the locked external Holy See jurisdiction and all Roman Curia / Nunciature institutions.
     */
    public function run(): void
    {
        $path = database_path('seeders/data/holy_see_curia.json');

        if (! file_exists($path)) {
            $this->command?->error("Holy See curia file not found at {$path}");

            return;
        }

        $institutions = json_decode(file_get_contents($path), true);

        if (! is_array($institutions)) {
            $this->command?->error("Invalid JSON in {$path}");

            return;
        }

        $holySee = Jurisdiction::query()->updateOrCreate(
            ['name' => 'The Holy See (Apostolic See)', 'type' => 'holy_see'],
            [
                'province' => 'Universal Church',
                'region' => 'Holy See',
                'city' => 'Vatican City',
                'state' => 'VA',
                'bishop' => 'Pope Leo XIV',
                'website' => 'https://www.vatican.va',
                'is_external' => true,
                'locked' => true,
            ]
        );

        EntityType::seedDefaults($holySee);

        $entityTypes = EntityType::withoutGlobalScope(TenantScope::class)
            ->where('jurisdiction_id', $holySee->id)
            ->pluck('id', 'slug');

        $count = 0;

        foreach ($institutions as $item) {
            $typeSlug = match ($item['curia_group'] ?? 'office') {
                'secretariat', 'dicastery' => EntityType::SLUG_SECRETARIAT,
                'economic' => EntityType::SLUG_COUNCIL,
                default => EntityType::SLUG_OFFICE,
            };

            Organization::withoutGlobalScope(TenantScope::class)->updateOrCreate(
                [
                    'jurisdiction_id' => $holySee->id,
                    'name' => $item['name'],
                ],
                [
                    'entity_type_id' => $entityTypes[$typeSlug] ?? $entityTypes[EntityType::SLUG_OFFICE] ?? null,
                    'website' => $item['website'] ?? null,
                    'phone' => $item['phone'] ?? null,
                    'address' => $item['address'] ?? null,
                    'custom_data' => [
                        'curia_slug' => $item['slug'],
                        'curia_group' => $item['curia_group'],
                        'latin_name' => $item['latin_name'] ?? null,
                        'former_name' => $item['former_name'] ?? null,
                        'leader_title' => $item['leader_title'] ?? null,
                        'leader_name' => $item['leader_name'] ?? null,
                        'competence' => $item['competence'] ?? null,
                    ],
                ]
            );

            $count++;
        }

        $this->command?->info("Seeded Holy See jurisdiction and {$count} Roman Curia / Nunciature institutions.");
    }
}
