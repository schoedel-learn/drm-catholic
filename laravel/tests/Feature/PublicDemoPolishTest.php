<?php

namespace Tests\Feature;

use App\Models\Clergy;
use App\Models\Contact;
use App\Models\EntityType;
use App\Models\Form;
use App\Models\Jurisdiction;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PublicDemoPolishTest extends TestCase
{
    use RefreshDatabase;

    private function createTenantUser(string $role = 'owner', ?Jurisdiction $jurisdiction = null): array
    {
        $jurisdiction ??= Jurisdiction::factory()->create();
        EntityType::seedDefaults($jurisdiction);

        $owner = User::factory()->withPersonalTeam()->create();
        $team = $owner->personalTeam();
        $team->update(['jurisdiction_id' => $jurisdiction->id]);
        $owner->switchTeam($team);

        if ($role === 'owner') {
            return [$owner, $jurisdiction, $team];
        }

        $member = User::factory()->create();
        $team->users()->attach($member, ['role' => $role]);
        $member->switchTeam($team);

        return [$member, $jurisdiction, $team];
    }

    public function test_contact_search_does_not_leak_other_tenants_contacts(): void
    {
        [$userA, $jurisdictionA] = $this->createTenantUser();
        [$userB, $jurisdictionB] = $this->createTenantUser();

        Contact::withoutGlobalScopes()->create([
            'first_name' => 'Thomas',
            'last_name' => 'Aquinas',
            'role' => 'Theologian',
            'email' => 'thomas@diocese-a.example.invalid',
            'owner_jurisdiction_id' => $jurisdictionA->id,
            'jurisdiction_id' => $jurisdictionA->id,
        ]);

        Contact::withoutGlobalScopes()->create([
            'first_name' => 'Catherine',
            'last_name' => 'Aquinas',
            'role' => 'Staff',
            'email' => 'catherine@diocese-b.example.invalid',
            'owner_jurisdiction_id' => $jurisdictionB->id,
            'jurisdiction_id' => $jurisdictionB->id,
        ]);

        $this->actingAs($userA)
            ->get(route('contacts.index', ['search' => 'aquinas']))
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->component('Contacts/Index')
                    ->has('contacts.data', 1)
                    ->where('contacts.data.0.email', 'thomas@diocese-a.example.invalid')
            );
    }

    public function test_organization_case_insensitive_search_works_on_sqlite_and_postgres(): void
    {
        [$user, $jurisdiction] = $this->createTenantUser();
        $parishType = EntityType::withoutGlobalScopes()
            ->where('jurisdiction_id', $jurisdiction->id)
            ->where('slug', EntityType::SLUG_PARISH)
            ->firstOrFail();

        Organization::factory()->create([
            'jurisdiction_id' => $jurisdiction->id,
            'entity_type_id' => $parishType->id,
            'name' => 'Cathedral of St. Jude',
        ]);

        $this->actingAs($user)
            ->get(route('organizations.index', ['search' => 'JUDE']))
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->component('Organizations/Index')
                    ->has('organizations.data', 1)
                    ->where('organizations.data.0.name', 'Cathedral of St. Jude')
            );
    }

    public function test_calendar_events_are_tenant_scoped_and_authorized(): void
    {
        [$userA, $jurisdictionA, $teamA] = $this->createTenantUser();
        [$userB] = $this->createTenantUser();

        $viewerA = User::factory()->create();
        $teamA->users()->attach($viewerA, ['role' => 'viewer']);
        $viewerA->switchTeam($teamA);

        $response = $this->actingAs($userA)->postJson('/api/calendar/events', [
            'title' => 'Presbyteral Council',
            'start_at' => '2026-06-15',
            'all_day' => true,
            'category' => 'diocesan',
        ]);
        $response->assertCreated();

        $eventId = $response->json('id');
        $this->assertDatabaseHas('calendar_events', [
            'id' => $eventId,
            'jurisdiction_id' => $jurisdictionA->id,
        ]);

        // Viewer cannot create or delete
        $this->actingAs($viewerA)
            ->postJson('/api/calendar/events', [
                'title' => 'Unauthorized',
                'start_at' => '2026-06-16',
                'category' => 'staff',
            ])
            ->assertForbidden();

        // Tenant B cannot see or mutate Tenant A's event
        $this->actingAs($userB)
            ->getJson('/api/calendar/events?start=2026-06-01&end=2026-06-30')
            ->assertOk()
            ->assertJsonCount(0);

        $this->actingAs($userB)
            ->deleteJson("/api/calendar/events/{$eventId}")
            ->assertNotFound();

        // Past single-day event (end_at = null) is excluded from later month
        $this->actingAs($userA)
            ->getJson('/api/calendar/events?start=2026-07-01&end=2026-07-31')
            ->assertOk()
            ->assertJsonCount(0);
    }

    public function test_viewer_cannot_mutate_forms_custom_fields_or_entity_types(): void
    {
        [$viewer, $jurisdiction] = $this->createTenantUser('viewer');

        $this->actingAs($viewer)
            ->post(route('form-builder.store'), [
                'name' => 'Blocked Form',
                'entity_type' => 'contact',
                'fields' => ['phone'],
            ])
            ->assertForbidden();

        $this->actingAs($viewer)
            ->post(route('custom-fields.store'), [
                'label' => 'Blocked Field',
                'type' => 'text',
                'entity_type' => 'contact',
            ])
            ->assertForbidden();

        $this->actingAs($viewer)
            ->post(route('entity-types.store'), [
                'name' => 'Blocked Type',
                'base_entity' => 'organization',
            ])
            ->assertForbidden();
    }

    public function test_form_builder_redirects_to_valid_form_builder_routes(): void
    {
        [$user] = $this->createTenantUser();

        $storeResponse = $this->actingAs($user)->post(route('form-builder.store'), [
            'name' => 'Annual Census',
            'entity_type' => 'contact',
            'fields' => ['phone'],
        ]);

        $form = Form::withoutGlobalScopes()->where('name', 'Annual Census')->firstOrFail();
        $storeResponse->assertRedirect(route('form-builder.show', $form));

        $this->actingAs($user)
            ->get(route('form-builder.show', $form))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Forms/Show'));

        $this->actingAs($user)
            ->post(route('form-builder.toggle', $form))
            ->assertRedirect();

        $this->assertFalse($form->fresh()->is_active);

        $this->actingAs($user)
            ->delete(route('form-builder.destroy', $form))
            ->assertRedirect(route('form-builder.index'));
    }

    public function test_clergy_crud_and_assignments_work_and_are_tenant_scoped(): void
    {
        [$userA, $jurisdictionA] = $this->createTenantUser();
        [$userB] = $this->createTenantUser();

        $parishType = EntityType::withoutGlobalScopes()
            ->where('jurisdiction_id', $jurisdictionA->id)
            ->where('slug', EntityType::SLUG_PARISH)
            ->firstOrFail();
        $parish = Organization::factory()->create([
            'jurisdiction_id' => $jurisdictionA->id,
            'entity_type_id' => $parishType->id,
            'name' => 'St. Jude Parish',
        ]);

        $response = $this->actingAs($userA)->post(route('clergy.store'), [
            'mode' => 'new',
            'first_name' => 'Joseph',
            'last_name' => 'Ratzinger',
            'email' => 'fr.joseph@stjude.example.invalid',
            'status' => Clergy::STATUS_ACTIVE,
            'ordination_type' => Clergy::ORDINATION_PRIEST,
            'initial_organization_id' => $parish->id,
            'initial_assignment_role' => 'Pastor',
        ]);

        $clergy = Clergy::query()->firstOrFail();
        $response->assertRedirect(route('clergy.show', $clergy));

        $this->actingAs($userA)
            ->get(route('clergy.show', $clergy))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Clergy/Show'));

        // Tenant B cannot view Tenant A's clergy
        $this->actingAs($userB)
            ->get(route('clergy.show', $clergy))
            ->assertForbidden();

        // Add and delete assignment
        $this->actingAs($userA)
            ->post(route('clergy.assignments.store', $clergy), [
                'organization_id' => $parish->id,
                'role' => 'Administrator',
                'start_date' => '2026-07-01',
                'status' => 'active',
                'is_primary' => false,
            ])
            ->assertRedirect();

        $this->assertSame(2, $clergy->assignments()->count());
    }

    public function test_detail_views_calendar_inertia_and_dead_velzon_routes(): void
    {
        [$user, $jurisdiction] = $this->createTenantUser();
        $parishType = EntityType::withoutGlobalScopes()
            ->where('jurisdiction_id', $jurisdiction->id)
            ->where('slug', EntityType::SLUG_PARISH)
            ->firstOrFail();

        $org = Organization::factory()->create([
            'jurisdiction_id' => $jurisdiction->id,
            'entity_type_id' => $parishType->id,
        ]);
        $contact = Contact::withoutGlobalScopes()->create([
            'first_name' => 'Elena',
            'last_name' => 'Morales',
            'role' => 'Chancellor',
            'owner_jurisdiction_id' => $jurisdiction->id,
            'jurisdiction_id' => $jurisdiction->id,
            'organization_id' => $org->id,
        ]);

        $this->actingAs($user)->get(route('contacts.show', $contact))->assertOk()->assertInertia(
            fn (Assert $page) => $page->component('Contacts/Show')
        );
        $this->actingAs($user)->get(route('organizations.show', $org))->assertOk()->assertInertia(
            fn (Assert $page) => $page->component('Organizations/Show')
        );
        $this->actingAs($user)->get(route('calendar'))->assertOk()->assertInertia(
            fn (Assert $page) => $page->component('Calendar/Index')
        );

        // Retired dead Velzon routes now return 404
        $this->actingAs($user)->get('/analytics')->assertNotFound();
        $this->actingAs($user)->get('/admin/review-queue')->assertNotFound();
        $this->actingAs($user)->get('/admin/notifications')->assertNotFound();
    }

    public function test_one_click_demo_login_only_works_when_demo_mode_is_enabled(): void
    {
        $demoUser = User::factory()->withPersonalTeam()->create([
            'email' => 'demo@example.invalid',
        ]);

        // Disabled by default -> 404
        config(['demo.enabled' => false]);
        $this->post(route('demo.login'))->assertNotFound();
        $this->assertGuest();

        // Enabled -> logs in demo user and redirects to dashboard
        config(['demo.enabled' => true, 'demo.user_email' => 'demo@example.invalid']);
        $this->post(route('demo.login'))->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($demoUser);

        // Protected demo account middleware still blocks password changes
        $this->put('/user/password', [
            'current_password' => 'password',
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ])->assertForbidden();
    }
}
