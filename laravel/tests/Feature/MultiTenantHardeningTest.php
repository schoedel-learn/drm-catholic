<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\EntityType;
use App\Models\Jurisdiction;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MultiTenantHardeningTest extends TestCase
{
    use RefreshDatabase;

    private function createBoundTenant(string $name = 'Diocese A'): array
    {
        $jurisdiction = Jurisdiction::factory()->create(['name' => $name]);
        $user = User::factory()->withPersonalTeam()->create();
        $user->currentTeam->forceFill(['jurisdiction_id' => $jurisdiction->id])->save();
        $user->refresh();

        return [$user, $jurisdiction];
    }

    public function test_unbound_team_fails_closed_and_sees_no_contacts(): void
    {
        [$userA, $jurisdictionA] = $this->createBoundTenant('Diocese A');
        $this->actingAs($userA);

        Contact::create([
            'owner_jurisdiction_id' => $jurisdictionA->id,
            'first_name' => 'Secret',
            'last_name' => 'Contact',
            'role' => 'Chancellor',
        ]);

        // Unbound user (currentTeam->jurisdiction_id === null) must see 0 records
        $unboundUser = User::factory()->withPersonalTeam()->create();
        $this->assertNull($unboundUser->currentTeam->jurisdiction_id);

        $this->actingAs($unboundUser);
        $this->assertSame(0, Contact::query()->count());
    }

    public function test_tenant_cannot_edit_another_diocese_jurisdiction(): void
    {
        [$userA, $jurisdictionA] = $this->createBoundTenant('Diocese A');
        $jurisdictionB = Jurisdiction::factory()->create(['name' => 'Diocese B']);

        // Editing another diocese -> 403
        $this->actingAs($userA)
            ->put(route('jurisdictions.update', $jurisdictionB), [
                'city' => 'Springfield',
                'state' => 'IL',
            ])
            ->assertForbidden();

        // Editing own diocese -> allowed
        $this->actingAs($userA)
            ->put(route('jurisdictions.update', $jurisdictionA), [
                'city' => 'Springfield',
                'state' => 'IL',
            ])
            ->assertRedirect();
    }

    public function test_task_cannot_be_assigned_to_user_outside_current_team(): void
    {
        [$userA, $jurisdictionA] = $this->createBoundTenant('Diocese A');
        [$userB] = $this->createBoundTenant('Diocese B');

        $this->actingAs($userA);
        $contact = Contact::create([
            'owner_jurisdiction_id' => $jurisdictionA->id,
            'first_name' => 'Alice',
            'last_name' => 'Miller',
            'role' => 'Director',
        ]);

        $this->post(route('activities.store'), [
            'subject_type' => 'contact',
            'subject_id' => $contact->id,
            'type' => 'task',
            'body' => 'Cross-tenant assignment attempt',
            'assigned_to' => $userB->id,
        ])->assertForbidden();
    }

    public function test_provision_diocese_tenant_command_is_idempotent(): void
    {
        $jurisdiction = Jurisdiction::factory()->create(['name' => 'Diocese of St. Matthew']);

        $this->artisan('tenant:provision', [
            '--jurisdiction' => $jurisdiction->id,
            '--email' => 'admin@stmatthew.example',
            '--name' => 'St. Matthew Admin',
            '--password' => 'StrongPass123!',
        ])->assertSuccessful();

        // Re-running should succeed without creating duplicate teams/users
        $this->artisan('tenant:provision', [
            '--jurisdiction' => $jurisdiction->id,
            '--email' => 'admin@stmatthew.example',
        ])->assertSuccessful();

        $this->assertSame(1, User::where('email', 'admin@stmatthew.example')->count());
        $this->assertSame(1, Team::where('jurisdiction_id', $jurisdiction->id)->count());
        $this->assertGreaterThan(0, EntityType::withoutGlobalScopes()->where('jurisdiction_id', $jurisdiction->id)->count());
    }
}
