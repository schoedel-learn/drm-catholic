<?php

namespace Tests\Feature\Api\V1;

use App\Models\EntityType;
use App\Models\Jurisdiction;
use Database\Seeders\RoleDefinitionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleDefinitionApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_lists_and_filters_canonical_roles(): void
    {
        $this->seed(RoleDefinitionSeeder::class);

        $all = $this->getJson('/api/v1/roles?limit=300');
        $all->assertOk()->assertJsonPath('count', 270);

        $dualOrg = $this->getJson('/api/v1/roles?scope=dual_org');
        $dualOrg->assertOk()->assertJsonPath('count', 43);

        $usccb = $this->getJson('/api/v1/roles?category=national_usccb');
        $usccb->assertOk()->assertJsonPath('count', 18);

        $parish = $this->getJson('/api/v1/roles?category=parish');
        $parish->assertOk()->assertJsonPath('count', 36);

        $school = $this->getJson('/api/v1/roles?category=school');
        $school->assertOk()->assertJsonPath('count', 30);

        $religious = $this->getJson('/api/v1/roles?category=religious_order');
        $religious->assertOk()->assertJsonPath('count', 12);

        $seminary = $this->getJson('/api/v1/roles?category=seminary');
        $seminary->assertOk()->assertJsonPath('count', 20);

        $cc = $this->getJson('/api/v1/roles?category=catholic_charities');
        $cc->assertOk()->assertJsonPath('count', 14);

        $sacred = $this->getJson('/api/v1/roles?category=sacred_site');
        $sacred->assertOk()->assertJsonPath('count', 6);

        $university = $this->getJson('/api/v1/roles?category=university');
        $university->assertOk()->assertJsonPath('count', 12);

        $healthcare = $this->getJson('/api/v1/roles?category=healthcare');
        $healthcare->assertOk()->assertJsonPath('count', 12);

        $search = $this->getJson('/api/v1/roles?query=chancellor');
        $search->assertOk();
        $slugs = collect($search->json('results'))->pluck('slug')->all();
        $this->assertContains('chancellor', $slugs);
        $this->assertContains('vice_chancellor', $slugs);
    }

    public function test_entity_type_defaults_include_dual_org_types(): void
    {
        $jurisdiction = Jurisdiction::factory()->create();

        EntityType::seedDefaults($jurisdiction);

        $slugs = EntityType::withoutGlobalScopes()
            ->where('jurisdiction_id', $jurisdiction->id)
            ->pluck('slug')
            ->all();

        $this->assertContains(EntityType::SLUG_AFFILIATED_AGENCY, $slugs);
        $this->assertContains(EntityType::SLUG_FOUNDATION, $slugs);
        $this->assertContains(EntityType::SLUG_COUNCIL, $slugs);
        $this->assertContains(EntityType::SLUG_SEMINARY, $slugs);
        $this->assertContains(EntityType::SLUG_HEALTHCARE, $slugs);
    }
}
