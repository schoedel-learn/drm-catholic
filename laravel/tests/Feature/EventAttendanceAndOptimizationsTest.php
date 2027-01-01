<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\CalendarEvent;
use App\Models\CalendarEventAttendee;
use App\Models\Contact;
use App\Models\ContactCertification;
use App\Models\FormationEnrollment;
use App\Models\FormationProgram;
use App\Models\Group;
use App\Models\GroupMembership;
use App\Models\Jurisdiction;
use App\Models\Organization;
use App\Models\Team;
use App\Models\User;
use App\Support\CsvExport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class EventAttendanceAndOptimizationsTest extends TestCase
{
    use RefreshDatabase;

    private function createTenantUser(string $jurisdictionName = 'Diocese of Alpha', string $role = 'admin'): array
    {
        $jurisdiction = Jurisdiction::factory()->create(['name' => $jurisdictionName]);
        $owner = User::factory()->withPersonalTeam()->create();
        $team = $owner->currentTeam;
        $team->forceFill(['jurisdiction_id' => $jurisdiction->id])->save();

        if ($role !== 'admin') {
            $member = User::factory()->create();
            $team->users()->attach($member, ['role' => $role]);
            $member->switchTeam($team);

            return [$member->fresh(), $team->fresh(), $jurisdiction];
        }

        return [$owner->fresh(), $team->fresh(), $jurisdiction];
    }

    public function test_csv_export_helper_sanitizes_formulas_and_preserves_phones(): void
    {
        $this->assertSame("'=SUM(A1:A2)", CsvExport::sanitizeCell('=SUM(A1:A2)'));
        $this->assertSame("'@cmd", CsvExport::sanitizeCell('@cmd'));
        $this->assertSame("'+cmd", CsvExport::sanitizeCell('+cmd'));
        $this->assertSame('+1 202-555-0101', CsvExport::sanitizeCell('+1 202-555-0101'));
        $this->assertSame('Safe Name', CsvExport::sanitizeCell('Safe Name'));
    }

    public function test_calendar_event_attendance_crud_bulk_add_checkin_and_export(): void
    {
        [$user, , $jurisdiction] = $this->createTenantUser();
        [$otherUser, , $otherJurisdiction] = $this->createTenantUser('Diocese of Beta');

        $org = Organization::create([
            'jurisdiction_id' => $jurisdiction->id,
            'name' => 'St. Mary Parish',
        ]);

        $c1 = Contact::create([
            'owner_jurisdiction_id' => $jurisdiction->id,
            'first_name' => 'Alice',
            'last_name' => 'Adams',
            'role' => 'DRE',
            'organization_id' => $org->id,
            'email' => 'alice@example.invalid',
            'phone' => '+1 555-0101',
        ]);
        $c2 = Contact::create([
            'owner_jurisdiction_id' => $jurisdiction->id,
            'first_name' => 'Bob',
            'last_name' => 'Baker',
            'role' => 'Catechist',
            'organization_id' => $org->id,
            'email' => 'bob@example.invalid',
        ]);
        $c3 = Contact::create([
            'owner_jurisdiction_id' => $jurisdiction->id,
            'first_name' => 'Clara',
            'last_name' => 'Clark',
            'role' => 'Council Member',
        ]);
        $foreignContact = Contact::create([
            'owner_jurisdiction_id' => $otherJurisdiction->id,
            'first_name' => 'Evil',
            'last_name' => 'Outsider',
            'role' => 'Outsider',
        ]);

        $group = Group::create([
            'jurisdiction_id' => $jurisdiction->id,
            'name' => 'Education Council',
            'type' => Group::TYPE_COUNCIL,
        ]);
        GroupMembership::create([
            'group_id' => $group->id,
            'member_type' => Contact::class,
            'member_id' => $c3->id,
        ]);

        $event = CalendarEvent::create([
            'jurisdiction_id' => $jurisdiction->id,
            'title' => 'Fall Catechetical Summit',
            'start_at' => now()->addDays(5),
            'all_day' => true,
            'category' => 'formation',
            'created_by' => $user->id,
        ]);

        // Add single contact + confirm foreign contact is ignored
        $this->actingAs($user)
            ->postJson(route('calendar.events.attendees.store', $event), [
                'contact_ids' => [$c1->id, $foreignContact->id],
                'status' => 'invited',
            ])
            ->assertCreated()
            ->assertJsonPath('added_count', 1)
            ->assertJsonPath('counts.total', 1);

        // Bulk add by organization (c1 updated idempotently, c2 added)
        $this->actingAs($user)
            ->postJson(route('calendar.events.attendees.store', $event), [
                'organization_id' => $org->id,
                'status' => 'rsvp_yes',
            ])
            ->assertCreated()
            ->assertJsonPath('counts.total', 2)
            ->assertJsonPath('counts.rsvp_yes', 2);

        // Bulk add by group (c3 added)
        $this->actingAs($user)
            ->postJson(route('calendar.events.attendees.store', $event), [
                'group_id' => $group->id,
                'status' => 'invited',
            ])
            ->assertCreated()
            ->assertJsonPath('counts.total', 3);

        // 1-tap check-in single attendee
        $att1 = CalendarEventAttendee::query()->where('calendar_event_id', $event->id)->where('contact_id', $c1->id)->firstOrFail();
        $this->actingAs($user)
            ->patchJson(route('calendar.events.attendees.update', [$event, $att1]), [
                'status' => 'attended',
            ])
            ->assertOk()
            ->assertJsonPath('counts.attended', 1);
        $this->assertNotNull($att1->fresh()->checked_in_at);

        // Calendar events feed includes attendee counts
        $this->actingAs($user)
            ->getJson('/api/calendar/events?start='.now()->toDateString().'&end='.now()->addDays(10)->toDateString())
            ->assertOk()
            ->assertJsonPath('0.extendedProps.attendees_count', 3)
            ->assertJsonPath('0.extendedProps.attended_count', 1);

        // Bulk check-in remaining
        $this->actingAs($user)
            ->postJson(route('calendar.events.attendees.bulk-checkin', $event), [
                'status' => 'attended',
            ])
            ->assertOk()
            ->assertJsonPath('counts.attended', 3);

        // CSV Export
        $csvResponse = $this->actingAs($user)
            ->get(route('calendar.events.attendees.export', $event))
            ->assertOk();
        $csv = $csvResponse->streamedContent();
        $this->assertStringContainsString('Alice Adams', $csv);
        $this->assertStringContainsString('+1 555-0101', $csv);
        $this->assertStringContainsString('attended', $csv);

        // Contact show page includes Diocesan Events Attended
        $this->actingAs($user)
            ->get(route('contacts.show', $c1))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Contacts/Show')
                ->has('eventAttendances', 1)
                ->where('eventAttendances.0.title', 'Fall Catechetical Summit')
                ->where('eventAttendances.0.status', 'attended'));

        // Cross-tenant isolation
        $this->actingAs($otherUser)
            ->getJson(route('calendar.events.attendees.index', $event))
            ->assertNotFound();

        // Remove attendee
        $this->actingAs($user)
            ->deleteJson(route('calendar.events.attendees.destroy', [$event, $att1]))
            ->assertOk()
            ->assertJsonPath('counts.total', 2);
    }

    public function test_formation_duplicate_guard_bulk_enroll_bulk_complete_and_filtered_export(): void
    {
        [$user, , $jurisdiction] = $this->createTenantUser();

        $org = Organization::create([
            'jurisdiction_id' => $jurisdiction->id,
            'name' => 'Holy Cross School',
        ]);
        $c1 = Contact::create([
            'owner_jurisdiction_id' => $jurisdiction->id,
            'first_name' => 'Maria',
            'last_name' => 'Gomez',
            'role' => 'Teacher',
            'organization_id' => $org->id,
        ]);
        $c2 = Contact::create([
            'owner_jurisdiction_id' => $jurisdiction->id,
            'first_name' => 'John',
            'last_name' => 'Smith',
            'role' => 'Catechist',
            'organization_id' => $org->id,
        ]);

        $program = FormationProgram::create([
            'jurisdiction_id' => $jurisdiction->id,
            'title' => 'Safe Environment Training',
            'type' => FormationProgram::TYPE_CERTIFICATION,
            'credit_hours' => 3,
            'validity_months' => 24,
            'grants_certification_name' => 'Safe Environment Certificate',
        ]);

        // Single enroll twice with same (program, session=null, contact) does NOT duplicate
        $this->actingAs($user)->post(route('formation.enrollments.store', $program), [
            'contact_id' => $c1->id,
            'status' => 'registered',
        ])->assertRedirect();

        $this->actingAs($user)->post(route('formation.enrollments.store', $program), [
            'contact_id' => $c1->id,
            'status' => 'attended',
        ])->assertRedirect();

        $this->assertSame(1, FormationEnrollment::query()->where('formation_program_id', $program->id)->where('contact_id', $c1->id)->count());

        // Bulk enroll by organization (c1 updated, c2 created -> total 2)
        $this->actingAs($user)->post(route('formation.enrollments.bulk', $program), [
            'organization_id' => $org->id,
            'status' => 'registered',
        ])->assertRedirect();

        $this->assertSame(2, FormationEnrollment::query()->where('formation_program_id', $program->id)->count());

        // Bulk complete & issue certifications idempotently
        $ids = FormationEnrollment::query()->where('formation_program_id', $program->id)->pluck('id')->all();
        $this->actingAs($user)->post(route('formation.enrollments.bulk-status', $program), [
            'enrollment_ids' => $ids,
            'status' => 'completed',
            'issue_certification' => true,
        ])->assertRedirect();

        $this->actingAs($user)->post(route('formation.enrollments.bulk-status', $program), [
            'enrollment_ids' => $ids,
            'status' => 'completed',
            'issue_certification' => true,
        ])->assertRedirect();

        $this->assertSame(2, ContactCertification::query()->where('formation_program_id', $program->id)->count());

        // Add a standalone certification for c1 (6 CEU hrs) and an expired cert for c2
        ContactCertification::create([
            'jurisdiction_id' => $jurisdiction->id,
            'contact_id' => $c1->id,
            'name' => 'External Liturgical Cert',
            'issued_at' => now()->subMonths(6)->toDateString(),
            'expires_at' => now()->addDays(20)->toDateString(),
            'credit_hours' => 6,
            'status' => ContactCertification::STATUS_ACTIVE,
        ]);
        ContactCertification::create([
            'jurisdiction_id' => $jurisdiction->id,
            'contact_id' => $c2->id,
            'name' => 'Old Expired Cert',
            'issued_at' => now()->subYears(3)->toDateString(),
            'expires_at' => now()->subDays(10)->toDateString(),
            'status' => ContactCertification::STATUS_ACTIVE,
        ]);

        // Standalone certification hours are included in totalFormationHours (3 + 6 = 9)
        $this->actingAs($user)
            ->get(route('contacts.show', $c1))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('totalFormationHours', 9));

        // Filter-aware CSV export (expiring_soon returns only External Liturgical Cert)
        $csv = $this->actingAs($user)
            ->get(route('formation.certifications.export', ['cert_status' => 'expiring_soon']))
            ->assertOk()
            ->streamedContent();
        $this->assertStringContainsString('External Liturgical Cert', $csv);
        $this->assertStringNotContainsString('Old Expired Cert', $csv);

        // Contacts Index certification_status filter
        $this->actingAs($user)
            ->get(route('contacts.index', ['certification_status' => 'expired']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('contacts.data', 1)
                ->where('contacts.data.0.id', $c2->id));

        $this->actingAs($user)
            ->get(route('contacts.index', ['certification_status' => 'expiring_soon']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('contacts.data', 1)
                ->where('contacts.data.0.id', $c1->id));

        // Formation Index certCounts SQL aggregate matches
        $this->actingAs($user)
            ->get(route('formation.index', ['tab' => 'certifications']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('certCounts.total', 4)
                ->where('certCounts.active', 3)
                ->where('certCounts.expiring_soon', 1)
                ->where('certCounts.expired', 1));
    }

    public function test_async_contact_search_and_task_aggregate_counts(): void
    {
        [$user, , $jurisdiction] = $this->createTenantUser();

        $c = Contact::create([
            'owner_jurisdiction_id' => $jurisdiction->id,
            'first_name' => 'Teresa',
            'last_name' => 'Avila',
            'role' => 'Coordinator',
        ]);

        // Async contact search supports ?type=contacts with empty query and single char
        $this->actingAs($user)
            ->getJson('/api/search?type=contacts&q=')
            ->assertOk()
            ->assertJsonPath('items.0.id', $c->id);

        $this->actingAs($user)
            ->getJson('/api/search?type=contacts&q=av')
            ->assertOk()
            ->assertJsonPath('items.0.title', 'Teresa Avila');

        // TaskController single conditional aggregate query counts
        Activity::create([
            'subject_type' => Contact::class,
            'subject_id' => $c->id,
            'type' => Activity::TYPE_TASK,
            'title' => 'Overdue Task',
            'body' => 'Check in',
            'due_at' => now()->subDays(2),
            'created_by' => $user->id,
            'assigned_to' => $user->id,
        ]);
        Activity::create([
            'subject_type' => Contact::class,
            'subject_id' => $c->id,
            'type' => Activity::TYPE_TASK,
            'title' => 'This Week Task',
            'body' => 'Call back',
            'due_at' => now()->addDays(2),
            'created_by' => $user->id,
        ]);
        Activity::create([
            'subject_type' => Contact::class,
            'subject_id' => $c->id,
            'type' => Activity::TYPE_TASK,
            'title' => 'Done Task',
            'body' => 'Finished',
            'completed_at' => now()->subDay(),
            'created_by' => $user->id,
        ]);

        $this->actingAs($user)
            ->get(route('tasks.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('counts.all_open', 2)
                ->where('counts.my_open', 2)
                ->where('counts.overdue', 1)
                ->where('counts.due_this_week', 1)
                ->where('counts.completed', 1));
    }
}
