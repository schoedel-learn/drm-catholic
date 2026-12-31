<?php

namespace Database\Seeders;

use App\Models\EntityType;
use App\Models\Jurisdiction;
use App\Models\Organization;
use App\Scopes\TenantScope;
use Illuminate\Database\Seeder;

class UsccbCommitteeSeeder extends Seeder
{
    /**
     * Seed the USCCB national conference jurisdiction (external) and all 39 committee/body organizations.
     */
    public function run(): void
    {
        $path = database_path('seeders/data/usccb_committees.json');

        if (! file_exists($path)) {
            $this->command?->error("USCCB committees file not found at {$path}");

            return;
        }

        $committees = json_decode(file_get_contents($path), true);

        if (! is_array($committees)) {
            $this->command?->error("Invalid JSON in {$path}");

            return;
        }

        $usccbJurisdiction = Jurisdiction::query()->updateOrCreate(
            ['name' => 'United States Conference of Catholic Bishops', 'type' => 'conference'],
            [
                'province' => 'National',
                'region' => 'National',
                'city' => 'Washington',
                'state' => 'DC',
                'website' => 'https://www.usccb.org',
                'is_external' => true,
            ]
        );

        EntityType::seedDefaults($usccbJurisdiction);

        $councilType = EntityType::withoutGlobalScope(TenantScope::class)
            ->where('jurisdiction_id', $usccbJurisdiction->id)
            ->where('slug', EntityType::SLUG_COUNCIL)
            ->first();

        Organization::withoutGlobalScope(TenantScope::class)->updateOrCreate(
            [
                'jurisdiction_id' => $usccbJurisdiction->id,
                'name' => 'United States Conference of Catholic Bishops (USCCB)',
            ],
            [
                'entity_type_id' => $councilType?->id,
                'website' => 'https://www.usccb.org',
                'custom_data' => [
                    'usccb_slug' => 'usccb_root',
                    'committee_type' => 'conference',
                    'parent_slug' => null,
                ],
            ]
        );

        $count = 0;

        foreach ($committees as $committee) {
            Organization::withoutGlobalScope(TenantScope::class)->updateOrCreate(
                [
                    'jurisdiction_id' => $usccbJurisdiction->id,
                    'name' => $committee['name'],
                ],
                [
                    'entity_type_id' => $councilType?->id,
                    'website' => 'https://www.usccb.org/committees',
                    'custom_data' => [
                        'usccb_slug' => $committee['slug'],
                        'committee_type' => $committee['type'],
                        'parent_slug' => $committee['parent'],
                    ],
                ]
            );

            $count++;
        }

        $this->command?->info("Seeded USCCB root + {$count} committee/body organizations.");
    }
}
