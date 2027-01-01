<?php

namespace Tests\Feature;

use App\Models\CalendarEvent;
use App\Models\Contact;
use App\Models\ContactCertification;
use App\Models\FormationEnrollment;
use App\Models\FormationProgram;
use App\Models\Jurisdiction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FormationCertificationTest extends TestCase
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

            return [$member, $jurisdiction, $team];
        }

        return [$owner, $jurisdiction, $team];
    }

    public function test_program_crud_and_tenant_isolation(): void
    {
        [$adminA, $dioceseA] = $this->createTenantUser();
        [$adminB] = $this->createTenantUser();

        $this->actingAs($adminA)->post(route('formation.store'), [
            'title' => 'Basic Catechist Certification',
            'code' => 'CAT-101',
            'type' => FormationProgram::TYPE_CERTIFICATION,
            'credit_hours' => 18,
            'validity_months' => 36,
            'grants_certification_name' => 'Basic Catechist Certificate',
        ])->assertRedirect();

        $program = FormationProgram::withoutGlobalScopes()
            ->where('jurisdiction_id', $dioceseA->id)
            ->firstOrFail();

        $this->actingAs($adminA)->put(route('formation.update', $program), [
            'title' => 'Updated Catechist Certification',
            'type' => FormationProgram::TYPE_CERTIFICATION,
            'credit_hours' => 20,
            'validity_months' => 36,
        ])->assertRedirect();

        $this->assertSame('Updated Catechist Certification', $program->fresh()->title);

        // Tenant B blocked
        $this->actingAs($adminB)->get(route('formation.show', $program))->assertNotFound();
        $this->actingAs($adminB)->put(route('formation.update', $program), [
            'title' => 'Hijack',
            'type' => FormationProgram::TYPE_COURSE,
        ])->assertNotFound();
        $this->actingAs($adminB)->delete(route('formation.destroy', $program))->assertNotFound();
    }

    public function test_scheduling_session_can_create_linked_calendar_event(): void
    {
        [$admin, $diocese] = $this->createTenantUser();

        $program = FormationProgram::withoutGlobalScopes()->create([
            'jurisdiction_id' => $diocese->id,
            'title' => 'Safe Environment Refresher',
            'type' => FormationProgram::TYPE_CONTINUING_ED,
        ]);

        $this->actingAs($admin)->post(route('formation.sessions.store', $program), [
            'title' => 'Spring 2027 Session',
            'start_at' => '2027-03-15T18:00',
            'end_at' => '2027-03-15T20:00',
            'location' => 'Pastoral Center',
            'add_to_calendar' => true,
        ])->assertRedirect();

        $session = $program->sessions()->firstOrFail();
        $this->assertNotNull($session->calendar_event_id);

        $this->assertDatabaseHas('calendar_events', [
            'id' => $session->calendar_event_id,
            'jurisdiction_id' => $diocese->id,
            'category' => 'formation',
            'location' => 'Pastoral Center',
        ]);

        // Deleting session cleans up linked calendar event
        $eventId = $session->calendar_event_id;
        $this->actingAs($admin)->delete(route('formation.sessions.destroy', [$program, $session]))->assertRedirect();
        $this->assertDatabaseMissing('calendar_events', ['id' => $eventId]);
    }

    public function test_enroll_complete_and_auto_issue_certification_with_expiration_and_tenant_check(): void
    {
        [$adminA, $dioceseA] = $this->createTenantUser();
        [, $dioceseB] = $this->createTenantUser();

        $contactA = Contact::withoutGlobalScopes()->create([
            'owner_jurisdiction_id' => $dioceseA->id,
            'jurisdiction_id' => $dioceseA->id,
            'first_name' => 'Maria',
            'last_name' => 'Gomez',
            'email' => 'maria.gomez@example.com',
            'role' => 'DRE',
        ]);
        $contactB = Contact::withoutGlobalScopes()->create([
            'owner_jurisdiction_id' => $dioceseB->id,
            'jurisdiction_id' => $dioceseB->id,
            'first_name' => 'Other',
            'last_name' => 'Person',
            'role' => 'Staff',
        ]);

        $program = FormationProgram::withoutGlobalScopes()->create([
            'jurisdiction_id' => $dioceseA->id,
            'title' => 'Master Catechist',
            'code' => 'CAT-201',
            'type' => FormationProgram::TYPE_CERTIFICATION,
            'credit_hours' => 24.5,
            'validity_months' => 36,
            'grants_certification_name' => 'Master Catechist Certificate',
            'sponsoring_office' => 'Office of Catechesis',
        ]);

        // Cross-tenant enrollment rejected
        $this->actingAs($adminA)->post(route('formation.enrollments.store', $program), [
            'contact_id' => $contactB->id,
        ])->assertSessionHasErrors(['contact_id']);

        // Valid enrollment
        $this->actingAs($adminA)->post(route('formation.enrollments.store', $program), [
            'contact_id' => $contactA->id,
            'status' => FormationEnrollment::STATUS_REGISTERED,
        ])->assertRedirect();

        $enrollment = $program->enrollments()->firstOrFail();

        // Mark completed and auto-issue certification
        $this->actingAs($adminA)->patch(route('formation.enrollments.update', [$program, $enrollment]), [
            'status' => FormationEnrollment::STATUS_COMPLETED,
            'completed_at' => '2026-12-01',
            'issue_certification' => true,
        ])->assertRedirect();

        $cert = ContactCertification::withoutGlobalScopes()
            ->where('formation_enrollment_id', $enrollment->id)
            ->firstOrFail();

        $this->assertSame('Master Catechist Certificate', $cert->name);
        $this->assertSame('2026-12-01', $cert->issued_at->toDateString());
        $this->assertSame('2029-12-01', $cert->expires_at->toDateString());
        $this->assertSame(24.5, $cert->credit_hours);
        $this->assertSame('Office of Catechesis', $cert->issuing_body);
    }

    public function test_manual_certification_statuses_and_contact_profile_display(): void
    {
        [$admin, $diocese] = $this->createTenantUser();

        $contact = Contact::withoutGlobalScopes()->create([
            'owner_jurisdiction_id' => $diocese->id,
            'jurisdiction_id' => $diocese->id,
            'first_name' => 'Thomas',
            'last_name' => 'Aquinas',
            'role' => 'Teacher',
        ]);

        $this->actingAs($admin)->post(route('formation.certifications.store'), [
            'contact_id' => $contact->id,
            'name' => 'Active Cert',
            'issued_at' => now()->subMonth()->toDateString(),
            'expires_at' => now()->addYear()->toDateString(),
            'credit_hours' => 10,
        ])->assertRedirect();

        $expiringSoon = ContactCertification::withoutGlobalScopes()->create([
            'jurisdiction_id' => $diocese->id,
            'contact_id' => $contact->id,
            'name' => 'Expiring Soon Cert',
            'issued_at' => now()->subYears(3)->toDateString(),
            'expires_at' => now()->addDays(20)->toDateString(),
            'status' => ContactCertification::STATUS_ACTIVE,
        ]);

        $expired = ContactCertification::withoutGlobalScopes()->create([
            'jurisdiction_id' => $diocese->id,
            'contact_id' => $contact->id,
            'name' => 'Expired Cert',
            'issued_at' => now()->subYears(4)->toDateString(),
            'expires_at' => now()->subDays(10)->toDateString(),
            'status' => ContactCertification::STATUS_ACTIVE,
        ]);

        $this->assertSame('expiring_soon', $expiringSoon->effectiveStatus());
        $this->assertSame('expired', $expired->effectiveStatus());

        $this->actingAs($admin)->patch(route('formation.certifications.update', $expiringSoon), [
            'status' => ContactCertification::STATUS_REVOKED,
        ])->assertRedirect();
        $this->assertSame('revoked', $expiringSoon->fresh()->effectiveStatus());

        // Contact profile displays certifications & history
        $this->actingAs($admin)->get(route('contacts.show', $contact))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Contacts/Show')
                ->has('certifications', 3));
    }

    public function test_global_search_and_csv_exports_cover_formation_and_certifications(): void
    {
        [$adminA, $dioceseA] = $this->createTenantUser();
        [, $dioceseB] = $this->createTenantUser();

        $program = FormationProgram::withoutGlobalScopes()->create([
            'jurisdiction_id' => $dioceseA->id,
            'title' => 'Liturgy Workshop',
            'code' => 'LIT-101',
            'type' => FormationProgram::TYPE_WORKSHOP,
            'credit_hours' => 6,
        ]);
        FormationProgram::withoutGlobalScopes()->create([
            'jurisdiction_id' => $dioceseB->id,
            'title' => 'Liturgy Secret Diocese B',
            'type' => FormationProgram::TYPE_WORKSHOP,
        ]);

        $contact = Contact::withoutGlobalScopes()->create([
            'owner_jurisdiction_id' => $dioceseA->id,
            'jurisdiction_id' => $dioceseA->id,
            'first_name' => '=SUM(1+1)',
            'last_name' => 'Lector',
            'role' => 'Staff',
        ]);

        FormationEnrollment::withoutGlobalScopes()->create([
            'jurisdiction_id' => $dioceseA->id,
            'formation_program_id' => $program->id,
            'contact_id' => $contact->id,
            'status' => FormationEnrollment::STATUS_COMPLETED,
            'hours_earned' => 6,
        ]);

        ContactCertification::withoutGlobalScopes()->create([
            'jurisdiction_id' => $dioceseA->id,
            'contact_id' => $contact->id,
            'formation_program_id' => $program->id,
            'name' => 'Liturgy Cert',
            'issued_at' => '2026-10-01',
            'expires_at' => '2029-10-01',
            'credit_hours' => 6,
        ]);

        // Global search finds Diocese A program only
        $this->actingAs($adminA)
            ->getJson(route('global-search', ['q' => 'Liturgy']))
            ->assertOk()
            ->assertJsonFragment(['label' => 'Formation & Courses'])
            ->assertJsonFragment(['title' => 'Liturgy Workshop'])
            ->assertJsonMissing(['title' => 'Liturgy Secret Diocese B']);

        // Program roster CSV export
        $rosterCsv = $this->actingAs($adminA)
            ->get(route('formation.export', $program))
            ->assertOk()
            ->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $rosterCsv);
        $this->assertStringContainsString("'=SUM(1+1) Lector", $rosterCsv);

        // Certifications CSV export
        $certCsv = $this->actingAs($adminA)
            ->get(route('formation.certifications.export'))
            ->assertOk()
            ->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $certCsv);
        $this->assertStringContainsString('Liturgy Cert', $certCsv);
    }
}
