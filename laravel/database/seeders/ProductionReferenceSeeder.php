<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class ProductionReferenceSeeder extends Seeder
{
    /**
     * Seed only shared, idempotent reference catalogs for production deployments.
     * Never seeds demo users, fictional dioceses, or local development fixtures.
     */
    public function run(): void
    {
        $this->call([
            JurisdictionSeeder::class,
            RoleDefinitionSeeder::class,
            LiturgicalCalendarSeeder::class,
            HolySeeSeeder::class,
            UsccbCommitteeSeeder::class,
        ]);
    }
}
