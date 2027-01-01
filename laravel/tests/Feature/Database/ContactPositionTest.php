<?php

namespace Tests\Feature\Database;

use App\Models\Contact;
use App\Models\ContactPosition;
use App\Models\Jurisdiction;
use App\Models\Organization;
use App\Models\RoleDefinition;
use Database\Seeders\RoleDefinitionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContactPositionTest extends TestCase
{
    use RefreshDatabase;

    public function test_lay_contact_can_hold_canonical_role_with_local_title_override(): void
    {
        $this->seed(RoleDefinitionSeeder::class);

        $jurisdiction = Jurisdiction::factory()->create();
        $diocesanOffice = Organization::create([
            'jurisdiction_id' => $jurisdiction->id,
            'name' => 'Diocesan Pastoral Center',
        ]);
        $contact = Contact::create([
            'owner_jurisdiction_id' => $jurisdiction->id,
            'jurisdiction_id' => $jurisdiction->id,
            'first_name' => 'Jordan',
            'last_name' => 'Ellis',
            'role' => 'Chief Financial Officer',
        ]);

        $cfoRole = RoleDefinition::system()->where('slug', 'chief_financial_officer')->firstOrFail();

        $position = ContactPosition::create([
            'contact_id' => $contact->id,
            'organization_id' => $diocesanOffice->id,
            'role_definition_id' => $cfoRole->id,
            'local_title' => 'Secretariat Director for Finance',
            'is_primary' => true,
            'status' => ContactPosition::STATUS_ACTIVE,
        ]);

        $this->assertSame('Secretariat Director for Finance', $position->display_title);
        $this->assertTrue($position->isCurrent());
        $this->assertSame(1, $contact->activePositions()->count());
        $this->assertSame(1, $cfoRole->positions()->count());
    }

    public function test_contact_can_hold_dual_org_role_across_two_organizations(): void
    {
        $this->seed(RoleDefinitionSeeder::class);

        $jurisdiction = Jurisdiction::factory()->create();
        $dioceseOffice = Organization::create([
            'jurisdiction_id' => $jurisdiction->id,
            'name' => 'Archdiocese Pastoral Center',
        ]);
        $catholicCharities = Organization::create([
            'jurisdiction_id' => $jurisdiction->id,
            'name' => 'Catholic Charities',
        ]);
        $executive = Contact::create([
            'owner_jurisdiction_id' => $jurisdiction->id,
            'jurisdiction_id' => $jurisdiction->id,
            'first_name' => 'Maria',
            'last_name' => 'Santos',
            'role' => 'Executive Director of Catholic Charities',
        ]);

        $dualRole = RoleDefinition::system()->where('slug', 'executive_director_catholic_charities')->firstOrFail();

        ContactPosition::create([
            'contact_id' => $executive->id,
            'organization_id' => $catholicCharities->id,
            'role_definition_id' => $dualRole->id,
            'local_title' => 'President and CEO',
            'is_primary' => true,
            'is_liaison' => false,
            'status' => ContactPosition::STATUS_ACTIVE,
        ]);

        ContactPosition::create([
            'contact_id' => $executive->id,
            'organization_id' => $dioceseOffice->id,
            'role_definition_id' => $dualRole->id,
            'local_title' => 'Diocesan Social Services Cabinet Liaison',
            'is_primary' => false,
            'is_liaison' => true,
            'status' => ContactPosition::STATUS_ACTIVE,
        ]);

        $this->assertSame(2, $executive->activePositions()->count());
        $this->assertSame(1, $executive->activePositions()->liaison()->count());
        $this->assertSame(1, $catholicCharities->currentPositions()->count());
        $this->assertSame(1, $dioceseOffice->currentPositions()->count());
        $this->assertSame(2, ContactPosition::forRoleSlug('executive_director_catholic_charities')->count());
    }
}
