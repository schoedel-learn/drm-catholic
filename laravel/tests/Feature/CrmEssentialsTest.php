<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Clergy;
use App\Models\Contact;
use App\Models\Group;
use App\Models\GroupMembership;
use App\Models\Jurisdiction;
use App\Models\Organization;
use App\Models\SavedView;
use App\Models\User;
use Database\Seeders\HolySeeSeeder;
use Database\Seeders\RoleDefinitionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CrmEssentialsTest extends TestCase
{
    use RefreshDatabase;

    private function createTenantUser(string $role = 'admin'): array
    {
        $jurisdiction = Jurisdiction::factory()->create();
        $owner = User::factory()->withPersonalTeam()->create();
        $team = $owner->currentTeam;
        $team->forceFill(['jurisdiction_id' => $jurisdiction->id])->save();

        if ($role !== 'admin') {
            $member = User::factory()->create();
            $team->users()->attach($member, ['role' => $role]);
            $member->switchTeam($team);

            return [$member, $jurisdiction, $team, $owner];
        }

        return [$owner, $jurisdiction, $team, $owner];
    }

    public function test_global_search_returns_tenant_scoped_grouped_results_and_holy_see(): void
    {
        $this->seed([RoleDefinitionSeeder::class, HolySeeSeeder::class]);
        [$userA, $dioceseA] = $this->createTenantUser();
        [$userB, $dioceseB] = $this->createTenantUser();

        $orgA = Organization::withoutGlobalScopes()->create([
            'jurisdiction_id' => $dioceseA->id,
            'name' => 'Cathedral of St. Jude',
            'address' => ['city' => 'St. Jude', 'state' => 'EX'],
        ]);
        $orgB = Organization::withoutGlobalScopes()->create([
            'jurisdiction_id' => $dioceseB->id,
            'name' => 'Cathedral Secret Other Diocese',
        ]);

        $contactA = Contact::withoutGlobalScopes()->create([
            'owner_jurisdiction_id' => $dioceseA->id,
            'jurisdiction_id' => $dioceseA->id,
            'organization_id' => $orgA->id,
            'first_name' => 'Carlos',
            'last_name' => 'Mendoza',
            'role' => 'Pastor',
            'email' => 'mendoza@stjude.example.invalid',
        ]);
        Contact::withoutGlobalScopes()->create([
            'owner_jurisdiction_id' => $dioceseB->id,
            'jurisdiction_id' => $dioceseB->id,
            'first_name' => 'Carlos',
            'last_name' => 'Mendoza',
            'role' => 'Hidden',
        ]);

        Clergy::create([
            'contact_id' => $contactA->id,
            'status' => Clergy::STATUS_ACTIVE,
            'ordination_type' => Clergy::ORDINATION_PRIEST,
        ]);

        Group::withoutGlobalScopes()->create([
            'jurisdiction_id' => $dioceseA->id,
            'name' => 'Mendoza Task Force',
            'type' => Group::TYPE_COMMITTEE,
        ]);

        // Search "Cathedral" — sees Diocese A org only, never Diocese B
        $this->actingAs($userA)
            ->getJson(route('global-search', ['q' => 'Cathedral']))
            ->assertOk()
            ->assertJsonMissing(['title' => $orgB->name])
            ->assertJsonFragment(['title' => 'Cathedral of St. Jude']);

        // Search "Mendoza" — returns Contact, Clergy, and Group (only Diocese A)
        $res = $this->actingAs($userA)->getJson(route('global-search', ['q' => 'Mendoza']))->assertOk();
        $keys = collect($res->json('groups'))->pluck('key')->all();
        $this->assertContains('contacts', $keys);
        $this->assertContains('clergy', $keys);
        $this->assertContains('groups', $keys);

        // Search "Doctrine" — returns Holy See institution
        $this->actingAs($userA)
            ->getJson(route('global-search', ['q' => 'Doctrine']))
            ->assertOk()
            ->assertJsonFragment(['label' => 'Holy See & Curia']);
    }

    public function test_saved_views_crud_visibility_and_tenant_isolation(): void
    {
        [$adminA, $dioceseA, $teamA] = $this->createTenantUser();
        [$adminB] = $this->createTenantUser();
        $viewerA = User::factory()->create();
        $teamA->users()->attach($viewerA, ['role' => 'viewer']);
        $viewerA->switchTeam($teamA);

        // Admin creates shared view
        $this->actingAs($adminA)
            ->post(route('saved-views.store'), [
                'entity_type' => 'contact',
                'name' => 'Clergy Only',
                'filters' => ['type' => 'clergy'],
                'is_shared' => true,
            ])
            ->assertRedirect();

        // Viewer creates private view (even if sending is_shared=true, forced private)
        $this->actingAs($viewerA)
            ->post(route('saved-views.store'), [
                'entity_type' => 'contact',
                'name' => 'My Private View',
                'filters' => ['search' => 'Elena'],
                'is_shared' => true,
            ])
            ->assertRedirect();

        $shared = SavedView::withoutGlobalScopes()->where('name', 'Clergy Only')->firstOrFail();
        $private = SavedView::withoutGlobalScopes()->where('name', 'My Private View')->firstOrFail();
        $this->assertTrue($shared->is_shared);
        $this->assertFalse($private->is_shared);

        // Viewer sees both shared and own private view
        $this->actingAs($viewerA)
            ->get(route('contacts.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('savedViews', 2));

        // Admin B cannot see or delete Diocese A's views
        $this->actingAs($adminB)
            ->get(route('contacts.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('savedViews', 0));

        $this->actingAs($adminB)
            ->delete(route('saved-views.destroy', $shared))
            ->assertNotFound();

        // Viewer can delete own private view
        $this->actingAs($viewerA)
            ->delete(route('saved-views.destroy', $private))
            ->assertRedirect();

        $this->assertDatabaseMissing('saved_views', ['id' => $private->id]);
    }

    public function test_directory_csv_exports_respect_filters_and_sanitize_formulas(): void
    {
        [$admin, $diocese] = $this->createTenantUser();

        $org = Organization::withoutGlobalScopes()->create([
            'jurisdiction_id' => $diocese->id,
            'name' => '=EVIL_ORG()',
            'email' => 'org@example.com',
            'phone' => '+1 555-0100',
        ]);
        Organization::withoutGlobalScopes()->create([
            'jurisdiction_id' => $diocese->id,
            'name' => 'Other Parish',
        ]);

        $contact = Contact::withoutGlobalScopes()->create([
            'owner_jurisdiction_id' => $diocese->id,
            'jurisdiction_id' => $diocese->id,
            'organization_id' => $org->id,
            'first_name' => '=SUM(1+1)',
            'last_name' => 'Tester',
            'email' => 'tester@example.com',
            'phone' => '+1 555-0123',
            'role' => 'Coordinator',
        ]);
        Clergy::create([
            'contact_id' => $contact->id,
            'status' => Clergy::STATUS_ACTIVE,
            'ordination_type' => Clergy::ORDINATION_PRIEST,
        ]);

        // Contacts export filtered
        $contactsCsv = $this->actingAs($admin)
            ->get(route('contacts.export', ['search' => 'Tester']))
            ->assertOk()
            ->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $contactsCsv);
        $this->assertStringContainsString("'=SUM(1+1)", $contactsCsv);
        $this->assertStringContainsString('"+1 555-0123"', $contactsCsv);

        // Organizations export filtered
        $orgsCsv = $this->actingAs($admin)
            ->get(route('organizations.export', ['search' => 'EVIL']))
            ->assertOk()
            ->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $orgsCsv);
        $this->assertStringContainsString("'=EVIL_ORG()", $orgsCsv);
        $this->assertStringNotContainsString('Other Parish', $orgsCsv);

        // Clergy export
        $clergyCsv = $this->actingAs($admin)
            ->get(route('clergy.export'))
            ->assertOk()
            ->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $clergyCsv);
        $this->assertStringContainsString('Tester', $clergyCsv);
    }

    public function test_contact_bulk_actions_add_to_group_and_log_activity_with_tenant_isolation(): void
    {
        [$adminA, $dioceseA] = $this->createTenantUser();
        [$adminB, $dioceseB] = $this->createTenantUser();

        $c1 = Contact::withoutGlobalScopes()->create([
            'owner_jurisdiction_id' => $dioceseA->id,
            'jurisdiction_id' => $dioceseA->id,
            'first_name' => 'One',
            'last_name' => 'Member',
            'role' => 'Staff',
        ]);
        $c2 = Contact::withoutGlobalScopes()->create([
            'owner_jurisdiction_id' => $dioceseA->id,
            'jurisdiction_id' => $dioceseA->id,
            'first_name' => 'Two',
            'last_name' => 'Member',
            'role' => 'Staff',
        ]);
        $groupA = Group::withoutGlobalScopes()->create([
            'jurisdiction_id' => $dioceseA->id,
            'name' => 'Safety Committee',
            'type' => Group::TYPE_COMMITTEE,
        ]);
        $groupB = Group::withoutGlobalScopes()->create([
            'jurisdiction_id' => $dioceseB->id,
            'name' => 'Other Diocese Group',
            'type' => Group::TYPE_COMMITTEE,
        ]);

        // Cross-tenant group blocked
        $this->actingAs($adminA)
            ->post(route('contacts.bulk-action'), [
                'action' => 'add_to_group',
                'contact_ids' => [$c1->id],
                'group_id' => $groupB->id,
            ])
            ->assertSessionHasErrors(['group_id']);

        // Add both contacts to groupA
        $this->actingAs($adminA)
            ->post(route('contacts.bulk-action'), [
                'action' => 'add_to_group',
                'contact_ids' => [$c1->id, $c2->id],
                'group_id' => $groupA->id,
                'member_role' => 'Representative',
            ])
            ->assertRedirect();

        $this->assertSame(2, GroupMembership::where('group_id', $groupA->id)->count());

        // Bulk log activity
        $this->actingAs($adminA)
            ->post(route('contacts.bulk-action'), [
                'action' => 'log_activity',
                'contact_ids' => [$c1->id, $c2->id],
                'activity_type' => 'email',
                'title' => 'Spring Retreat Invite',
                'body' => 'Sent invitation email to committee members.',
            ])
            ->assertRedirect();

        $this->assertSame(2, Activity::withoutGlobalScopes()->where('title', 'Spring Retreat Invite')->count());
        $this->assertSame(0, Activity::withoutGlobalScopes()->where('jurisdiction_id', $dioceseB->id)->count());
    }

    public function test_tasks_inbox_filters_views_and_is_tenant_scoped(): void
    {
        [$adminA, $dioceseA] = $this->createTenantUser();
        [$adminB, $dioceseB] = $this->createTenantUser();

        $contactA = Contact::withoutGlobalScopes()->create([
            'owner_jurisdiction_id' => $dioceseA->id,
            'jurisdiction_id' => $dioceseA->id,
            'first_name' => 'Alpha',
            'last_name' => 'Contact',
            'role' => 'Pastor',
        ]);
        $contactB = Contact::withoutGlobalScopes()->create([
            'owner_jurisdiction_id' => $dioceseB->id,
            'jurisdiction_id' => $dioceseB->id,
            'first_name' => 'Beta',
            'last_name' => 'Contact',
            'role' => 'Pastor',
        ]);

        Activity::withoutGlobalScopes()->create([
            'jurisdiction_id' => $dioceseA->id,
            'subject_type' => Contact::class,
            'subject_id' => $contactA->id,
            'type' => Activity::TYPE_TASK,
            'title' => 'Overdue Task',
            'body' => 'Call pastor',
            'due_at' => now()->subDays(2),
            'created_by' => $adminA->id,
            'assigned_to' => $adminA->id,
        ]);
        Activity::withoutGlobalScopes()->create([
            'jurisdiction_id' => $dioceseA->id,
            'subject_type' => Contact::class,
            'subject_id' => $contactA->id,
            'type' => Activity::TYPE_TASK,
            'title' => 'This Week Task',
            'body' => 'Send packet',
            'due_at' => now()->addDays(2),
            'created_by' => $adminA->id,
        ]);
        Activity::withoutGlobalScopes()->create([
            'jurisdiction_id' => $dioceseA->id,
            'subject_type' => Contact::class,
            'subject_id' => $contactA->id,
            'type' => Activity::TYPE_TASK,
            'title' => 'Completed Task',
            'body' => 'Done',
            'completed_at' => now(),
            'created_by' => $adminA->id,
        ]);
        Activity::withoutGlobalScopes()->create([
            'jurisdiction_id' => $dioceseB->id,
            'subject_type' => Contact::class,
            'subject_id' => $contactB->id,
            'type' => Activity::TYPE_TASK,
            'title' => 'Tenant B Secret Task',
            'body' => 'Hidden',
            'created_by' => $adminB->id,
        ]);

        $this->actingAs($adminA)
            ->get(route('tasks.index', ['view' => 'all_open']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tasks/Index')
                ->where('counts.all_open', 2)
                ->where('counts.overdue', 1)
                ->where('counts.due_this_week', 1)
                ->where('counts.completed', 1)
                ->has('tasks.data', 2));

        $this->actingAs($adminA)
            ->get(route('tasks.index', ['view' => 'overdue']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('tasks.data', 1)
                ->where('tasks.data.0.title', 'Overdue Task'));
    }

    public function test_groups_crud_members_export_and_tenant_isolation(): void
    {
        [$adminA, $dioceseA] = $this->createTenantUser();
        [$adminB] = $this->createTenantUser();

        $this->actingAs($adminA)->post(route('groups.store'), [
            'name' => 'Presbyteral Council',
            'type' => Group::TYPE_COUNCIL,
            'description' => 'Priests advisory council',
        ])->assertRedirect();

        $group = Group::withoutGlobalScopes()->where('jurisdiction_id', $dioceseA->id)->firstOrFail();

        $contact = Contact::withoutGlobalScopes()->create([
            'owner_jurisdiction_id' => $dioceseA->id,
            'jurisdiction_id' => $dioceseA->id,
            'first_name' => 'Michael',
            'last_name' => 'Connor',
            'email' => 'm.connor@example.com',
            'role' => 'Pastor',
        ]);
        $org = Organization::withoutGlobalScopes()->create([
            'jurisdiction_id' => $dioceseA->id,
            'name' => 'St. Mary Parish',
        ]);

        $this->actingAs($adminA)->post(route('groups.members.store', $group), [
            'member_type' => 'contact',
            'member_id' => $contact->id,
            'role' => 'Chair',
            'start_date' => '2025-07-01',
        ])->assertRedirect();

        $this->actingAs($adminA)->post(route('groups.members.store', $group), [
            'member_type' => 'organization',
            'member_id' => $org->id,
            'role' => 'Host Parish',
        ])->assertRedirect();

        // Roster CSV export
        $csv = $this->actingAs($adminA)
            ->get(route('groups.export', $group))
            ->assertOk()
            ->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('Michael Connor', $csv);
        $this->assertStringContainsString('St. Mary Parish', $csv);

        // Tenant B blocked
        $this->actingAs($adminB)->get(route('groups.show', $group))->assertNotFound();
        $this->actingAs($adminB)->get(route('groups.export', $group))->assertNotFound();
        $this->actingAs($adminB)->delete(route('groups.destroy', $group))->assertNotFound();
    }
}
