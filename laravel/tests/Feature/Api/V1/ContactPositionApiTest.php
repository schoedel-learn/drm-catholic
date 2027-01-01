<?php

namespace Tests\Feature\Api\V1;

use App\Models\Contact;
use App\Models\ContactPosition;
use App\Models\Jurisdiction;
use App\Models\Organization;
use App\Models\RoleDefinition;
use App\Models\User;
use Database\Seeders\RoleDefinitionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ContactPositionApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_can_crud_contact_positions(): void
    {
        $this->seed(RoleDefinitionSeeder::class);

        $jurisdiction = Jurisdiction::factory()->create();
        $user = User::factory()->withPersonalTeam()->create();
        $user->currentTeam->forceFill(['jurisdiction_id' => $jurisdiction->id])->save();
        Sanctum::actingAs($user);

        $diocesanOffice = Organization::withoutGlobalScopes()->create([
            'jurisdiction_id' => $jurisdiction->id,
            'name' => 'Diocesan Pastoral Center',
        ]);
        $contact = Contact::withoutGlobalScopes()->create([
            'owner_jurisdiction_id' => $jurisdiction->id,
            'jurisdiction_id' => $jurisdiction->id,
            'first_name' => 'Alex',
            'last_name' => 'Rivera',
            'role' => 'Chancellor',
        ]);
        $role = RoleDefinition::system()->where('slug', 'chancellor')->firstOrFail();

        $created = $this->postJson("/api/v1/contacts/{$contact->id}/positions", [
            'organization_id' => $diocesanOffice->id,
            'role_definition_id' => $role->id,
            'local_title' => 'Archdiocesan Chancellor',
            'is_primary' => true,
        ]);

        $created->assertCreated()
            ->assertJsonPath('display_title', 'Archdiocesan Chancellor')
            ->assertJsonPath('role_slug', 'chancellor')
            ->assertJsonPath('is_primary', true);

        $positionId = $created->json('id');

        $this->getJson("/api/v1/contacts/{$contact->id}/positions")
            ->assertOk()
            ->assertJsonPath('count', 1);

        $this->patchJson("/api/v1/contact-positions/{$positionId}", [
            'status' => ContactPosition::STATUS_COMPLETED,
        ])->assertOk()->assertJsonPath('status', 'completed');

        $this->deleteJson("/api/v1/contact-positions/{$positionId}")
            ->assertNoContent();

        $this->assertSame(0, ContactPosition::count());
    }

    public function test_endpoints_require_authentication(): void
    {
        $this->getJson('/api/v1/contacts/00000000-0000-0000-0000-000000000001/positions')
            ->assertUnauthorized();
    }
}
