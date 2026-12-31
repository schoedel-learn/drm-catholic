<?php

namespace Tests\Feature\Database;

use App\Models\Jurisdiction;
use App\Models\RoleDefinition;
use Database\Seeders\RoleDefinitionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleDefinitionSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_seeds_100_diocesan_and_10_dual_org_system_roles(): void
    {
        $this->seed(RoleDefinitionSeeder::class);

        $this->assertSame(110, RoleDefinition::system()->count());
        $this->assertSame(100, RoleDefinition::system()->diocesan()->count());
        $this->assertSame(10, RoleDefinition::system()->dualOrg()->count());

        $vicarGeneral = RoleDefinition::system()->where('slug', 'vicar_general')->first();
        $this->assertNotNull($vicarGeneral);
        $this->assertSame('Vicar General', $vicarGeneral->common_name);
        $this->assertSame('Vicarius Generalis', $vicarGeneral->canonical_name);
        $this->assertSame(3, $vicarGeneral->importance_rank);
        $this->assertFalse($vicarGeneral->isDualOrg());

        $catholicCharities = RoleDefinition::system()->where('slug', 'executive_director_catholic_charities')->first();
        $this->assertNotNull($catholicCharities);
        $this->assertTrue($catholicCharities->isDualOrg());
        $this->assertSame('Catholic Charities (501(c)(3))', $catholicCharities->typical_affiliated_org);
    }

    public function test_seeder_is_idempotent(): void
    {
        $this->seed(RoleDefinitionSeeder::class);
        $this->seed(RoleDefinitionSeeder::class);

        $this->assertSame(110, RoleDefinition::count());
    }

    public function test_for_jurisdiction_scope_includes_system_and_custom_roles(): void
    {
        $this->seed(RoleDefinitionSeeder::class);

        $jurisdictionA = Jurisdiction::factory()->create();
        $jurisdictionB = Jurisdiction::factory()->create();

        RoleDefinition::create([
            'jurisdiction_id' => $jurisdictionA->id,
            'slug' => 'custom_office_director',
            'common_name' => 'Custom Office Director',
            'category' => RoleDefinition::CATEGORY_ADMINISTRATION,
            'scope' => RoleDefinition::SCOPE_DIOCESAN,
            'is_system' => false,
            'is_active' => true,
        ]);

        $this->assertSame(111, RoleDefinition::forJurisdiction($jurisdictionA->id)->count());
        $this->assertSame(110, RoleDefinition::forJurisdiction($jurisdictionB->id)->count());
    }
}
