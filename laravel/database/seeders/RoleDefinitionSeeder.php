<?php

namespace Database\Seeders;

use App\Models\RoleDefinition;
use Illuminate\Database\Seeder;

class RoleDefinitionSeeder extends Seeder
{
    /**
     * Seed the global system role_definitions catalog (100 diocesan + 10 dual-org roles).
     */
    public function run(): void
    {
        $path = database_path('seeders/data/diocesan_roles.json');

        if (! file_exists($path)) {
            $this->command?->error("Role catalog file not found at {$path}");

            return;
        }

        $roles = json_decode(file_get_contents($path), true);

        if (! is_array($roles)) {
            $this->command?->error("Invalid JSON in {$path}");

            return;
        }

        $count = 0;

        foreach ($roles as $role) {
            RoleDefinition::updateOrCreate(
                [
                    'jurisdiction_id' => null,
                    'slug' => $role['slug'],
                ],
                [
                    'common_name' => $role['common_name'],
                    'canonical_name' => $role['canonical_name'] ?? null,
                    'canon_reference' => $role['canon_reference'] ?? null,
                    'tier' => $role['tier'] ?? null,
                    'importance_rank' => $role['importance_rank'] ?? null,
                    'category' => $role['category'],
                    'scope' => $role['scope'] ?? RoleDefinition::SCOPE_DIOCESAN,
                    'parent_office' => $role['parent_office'] ?? null,
                    'typical_affiliated_org' => $role['typical_affiliated_org'] ?? null,
                    'description' => $role['description'] ?? null,
                    'aliases' => $role['aliases'] ?? [],
                    'is_system' => true,
                    'is_active' => true,
                ]
            );

            $count++;
        }

        $this->command?->info("Seeded {$count} canonical diocesan and dual-org role definitions.");
    }
}
