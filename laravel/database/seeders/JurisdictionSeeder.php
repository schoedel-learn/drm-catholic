<?php

namespace Database\Seeders;

use App\Models\Jurisdiction;
use Illuminate\Database\Seeder;

class JurisdictionSeeder extends Seeder
{
    /**
     * Seed the 196 USCCB-scoped U.S. Catholic jurisdictions with ecclesiastical provinces and regions.
     */
    public function run(): void
    {
        $path = database_path('seeders/data/us_jurisdictions.json');

        if (! file_exists($path)) {
            $this->command?->error("Jurisdictions file not found at {$path}");

            return;
        }

        $jurisdictions = json_decode(file_get_contents($path), true);

        if (! is_array($jurisdictions)) {
            $this->command?->error("Invalid JSON in {$path}");

            return;
        }

        $count = 0;

        foreach ($jurisdictions as $row) {
            Jurisdiction::updateOrCreate(
                [
                    'name' => $row['name'],
                    'type' => $row['type'],
                ],
                [
                    'province' => $row['province'] ?? '',
                    'region' => $row['region'] ?? null,
                    'city' => $row['city'],
                    'state' => $row['state'],
                ]
            );

            $count++;
        }

        $this->command?->info("Seeded {$count} USCCB-scoped jurisdictions.");
    }
}
