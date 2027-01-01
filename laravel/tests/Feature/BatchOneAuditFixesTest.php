<?php

namespace Tests\Feature;

use App\Models\CalendarEvent;
use App\Models\CalendarEventAttendee;
use App\Models\Contact;
use App\Models\Jurisdiction;
use App\Models\RoleDefinition;
use App\Models\User;
use App\Support\FormFieldLabels;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BatchOneAuditFixesTest extends TestCase
{
    use RefreshDatabase;

    private function createTenantUser(): array
    {
        $jurisdiction = Jurisdiction::factory()->create();
        $user = User::factory()->withPersonalTeam()->create();
        $team = $user->currentTeam;
        $team->forceFill(['jurisdiction_id' => $jurisdiction->id])->save();

        return [$user->fresh(), $jurisdiction];
    }

    public function test_calendar_event_includes_inclusive_end_date_and_all_day_uses_date_only_string(): void
    {
        [$user, $jurisdiction] = $this->createTenantUser();

        $event = CalendarEvent::create([
            'jurisdiction_id' => $jurisdiction->id,
            'title' => 'Clergy Convocation',
            'start_at' => '2027-01-04 00:00:00',
            'end_at' => '2027-01-06 00:00:00',
            'all_day' => true,
            'category' => 'diocesan',
            'created_by' => $user->id,
        ]);

        $contact = Contact::create([
            'owner_jurisdiction_id' => $jurisdiction->id,
            'first_name' => 'Peter',
            'last_name' => 'Rock',
            'role' => 'Pastor',
        ]);

        CalendarEventAttendee::create([
            'jurisdiction_id' => $jurisdiction->id,
            'calendar_event_id' => $event->id,
            'contact_id' => $contact->id,
            'status' => CalendarEventAttendee::STATUS_ATTENDED,
            'checked_in_at' => now(),
        ]);

        // FullCalendar payload preserves exclusive end (+1 day) AND provides exact end_date_inclusive
        $payload = $event->toFullCalendarEvent();
        $this->assertSame('2027-01-04', $payload['start']);
        $this->assertSame('2027-01-07', $payload['end']);
        $this->assertSame('2027-01-06', $payload['extendedProps']['end_date_inclusive']);

        // Contact show serializes all-day event start_at as date-only string (prevents UTC day shift)
        $this->actingAs($user)
            ->get(route('contacts.show', $contact))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('eventAttendances.0.start_at', '2027-01-04')
                ->where('eventAttendances.0.all_day', true));
    }

    public function test_dashboard_serializes_all_day_upcoming_events_as_date_only_string(): void
    {
        [$user, $jurisdiction] = $this->createTenantUser();

        $date = now()->addDays(4)->toDateString();

        CalendarEvent::create([
            'jurisdiction_id' => $jurisdiction->id,
            'title' => 'Presbyteral Council Meeting',
            'start_at' => $date.' 00:00:00',
            'all_day' => true,
            'category' => 'diocesan',
            'created_by' => $user->id,
        ]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('upcomingEvents.0.start_at', $date)
                ->where('upcomingEvents.0.all_day', true));
    }

    public function test_roles_index_search_matches_aliases_and_shares_category_labels(): void
    {
        [$user] = $this->createTenantUser();

        RoleDefinition::create([
            'slug' => 'lay_ecclesial_minister',
            'common_name' => 'Lay Ecclesial Minister',
            'category' => RoleDefinition::CATEGORY_PASTORAL,
            'scope' => RoleDefinition::SCOPE_DIOCESAN,
            'aliases' => ['LEM', 'Parish Life Coordinator'],
            'is_system' => true,
            'is_active' => true,
        ]);

        RoleDefinition::create([
            'slug' => 'chancellor',
            'common_name' => 'Chancellor',
            'category' => RoleDefinition::CATEGORY_ADMINISTRATION,
            'scope' => RoleDefinition::SCOPE_DIOCESAN,
            'aliases' => ['Chief Archivist'],
            'is_system' => true,
            'is_active' => true,
        ]);

        $this->actingAs($user)
            ->get(route('roles.index', ['search' => 'LEM']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('roles', 1)
                ->where('roles.0.slug', 'lay_ecclesial_minister')
                ->where('categoryLabels.pastoral', 'Pastoral & Ministry')
                ->where('categoryLabels.universal_holy_see', 'Holy See & Curia'));

        $this->assertSame('Parish / Organization', FormFieldLabels::STANDARD['organization_id']);
    }
}
