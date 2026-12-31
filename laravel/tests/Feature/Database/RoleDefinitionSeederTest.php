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

    public function test_it_seeds_all_canonical_system_roles(): void
    {
        $this->seed(RoleDefinitionSeeder::class);

        $this->assertSame(286, RoleDefinition::system()->count());
        $this->assertSame(243, RoleDefinition::system()->diocesan()->count());
        $this->assertSame(43, RoleDefinition::system()->dualOrg()->count());
        $this->assertSame(18, RoleDefinition::system()->where('category', RoleDefinition::CATEGORY_NATIONAL_USCCB)->count());
        $this->assertSame(38, RoleDefinition::system()->where('category', RoleDefinition::CATEGORY_PARISH)->count());
        $this->assertSame(30, RoleDefinition::system()->where('category', RoleDefinition::CATEGORY_SCHOOL)->count());
        $this->assertSame(12, RoleDefinition::system()->where('category', RoleDefinition::CATEGORY_RELIGIOUS_ORDER)->count());
        $this->assertSame(20, RoleDefinition::system()->where('category', RoleDefinition::CATEGORY_SEMINARY)->count());
        $this->assertSame(14, RoleDefinition::system()->where('category', RoleDefinition::CATEGORY_CATHOLIC_CHARITIES)->count());
        $this->assertSame(6, RoleDefinition::system()->where('category', RoleDefinition::CATEGORY_SACRED_SITE)->count());
        $this->assertSame(12, RoleDefinition::system()->where('category', RoleDefinition::CATEGORY_UNIVERSITY)->count());
        $this->assertSame(12, RoleDefinition::system()->where('category', RoleDefinition::CATEGORY_HEALTHCARE)->count());
        $this->assertSame(12, RoleDefinition::system()->where('category', RoleDefinition::CATEGORY_UNIVERSAL_HOLY_SEE)->count());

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

        $this->assertSame(286, RoleDefinition::count());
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

        $this->assertSame(287, RoleDefinition::forJurisdiction($jurisdictionA->id)->count());
        $this->assertSame(286, RoleDefinition::forJurisdiction($jurisdictionB->id)->count());
    }
}
