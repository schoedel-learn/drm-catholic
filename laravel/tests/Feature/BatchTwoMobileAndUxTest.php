<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Contact;
use App\Models\ContactCertification;
use App\Models\Jurisdiction;
use App\Models\Organization;
use App\Models\User;
use App\Models\VerificationFlag;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BatchTwoMobileAndUxTest extends TestCase
{
    use RefreshDatabase;

    private function createTenantWithMember(): array
    {
        $jurisdiction = Jurisdiction::factory()->create();
        $owner = User::factory()->withPersonalTeam()->create();
        $team = $owner->currentTeam;
        $team->forceFill(['jurisdiction_id' => $jurisdiction->id])->save();

        $member = User::factory()->create();
        $team->users()->attach($member, ['role' => 'editor']);
        $member->switchTeam($team);

        return [$owner->fresh(), $member->fresh(), $jurisdiction, $team->fresh()];
    }

    public function test_activity_update_edits_and_reassigns_within_team_and_rejects_outsiders(): void
    {
        [$owner, $member, $jurisdiction] = $this->createTenantWithMember();
        [$outsider] = $this->createTenantWithMember();

        $contact = Contact::create([
            'owner_jurisdiction_id' => $jurisdiction->id,
            'first_name' => 'John',
            'last_name' => 'Newman',
            'role' => 'Pastor',
        ]);

        $task = Activity::create([
            'jurisdiction_id' => $jurisdiction->id,
            'subject_type' => Contact::class,
            'subject_id' => $contact->id,
            'type' => Activity::TYPE_TASK,
            'title' => 'Initial Title',
            'body' => 'Initial Body',
            'due_at' => now()->addDays(2),
            'created_by' => $owner->id,
            'assigned_to' => $owner->id,
        ]);

        // Edit and reassign to valid team member
        $this->actingAs($owner)
            ->patch(route('activities.update', $task), [
                'title' => 'Updated Title',
                'body' => 'Updated Body',
                'due_at' => '2027-02-15',
                'assigned_to' => $member->id,
            ])
            ->assertRedirect();

        $task->refresh();
        $this->assertSame('Updated Title', $task->title);
        $this->assertSame('Updated Body', $task->body);
        $this->assertSame('2027-02-15', $task->due_at->toDateString());
        $this->assertSame($member->id, $task->assigned_to);

        // Assigning to an outsider from another diocese returns 403
        $this->actingAs($owner)
            ->patch(route('activities.update', $task), [
                'assigned_to' => $outsider->id,
            ])
            ->assertForbidden();

        // Contact show passes teamMembers and tasks index exposes assigned_to
        $this->actingAs($owner)
            ->get(route('contacts.show', $contact))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('teamMembers', 2)
                ->where('activities.0.assignee_name', $member->name)
                ->where('activities.0.assigned_to', $member->id));

        $this->actingAs($owner)
            ->get(route('tasks.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('tasks.data.0.assigned_to', $member->id)
                ->where('tasks.data.0.assignee_name', $member->name));
    }

    public function test_inertia_shares_tenant_scoped_attention_counts(): void
    {
        [$ownerA, , $dioceseA] = $this->createTenantWithMember();
        [$ownerB, , $dioceseB] = $this->createTenantWithMember();

        $contactA = Contact::create([
            'owner_jurisdiction_id' => $dioceseA->id,
            'first_name' => 'Rose',
            'last_name' => 'Lima',
            'role' => 'Catechist',
        ]);
        $orgB = Organization::create([
            'jurisdiction_id' => $dioceseB->id,
            'name' => 'Other Diocese Parish',
        ]);

        // Tenant A: 1 overdue task, 1 pending verification, 1 expiring cert
        Activity::create([
            'jurisdiction_id' => $dioceseA->id,
            'subject_type' => Contact::class,
            'subject_id' => $contactA->id,
            'type' => Activity::TYPE_TASK,
            'title' => 'Past Due Call',
            'body' => 'Call soon',
            'due_at' => now()->subDays(3),
            'created_by' => $ownerA->id,
        ]);
        VerificationFlag::create([
            'jurisdiction_id' => $dioceseA->id,
            'subject_type' => 'contact',
            'subject_id' => $contactA->id,
            'subject_label' => 'Rose Lima',
            'field_name' => 'phone',
            'current_value' => '111',
            'suggested_value' => '222',
            'status' => VerificationFlag::STATUS_PENDING,
        ]);
        ContactCertification::create([
            'jurisdiction_id' => $dioceseA->id,
            'contact_id' => $contactA->id,
            'name' => 'Safe Environment',
            'issued_at' => now()->subYear()->toDateString(),
            'expires_at' => now()->addDays(20)->toDateString(),
            'status' => ContactCertification::STATUS_ACTIVE,
        ]);

        // Tenant B: 1 pending verification (must NOT leak into A)
        VerificationFlag::create([
            'jurisdiction_id' => $dioceseB->id,
            'subject_type' => 'organization',
            'subject_id' => $orgB->id,
            'subject_label' => 'Other Diocese Parish',
            'field_name' => 'phone',
            'current_value' => '333',
            'suggested_value' => '444',
            'status' => VerificationFlag::STATUS_PENDING,
        ]);

        $this->actingAs($ownerA)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('attentionCounts.overdue_tasks', 1)
                ->where('attentionCounts.pending_verifications', 1)
                ->where('attentionCounts.expiring_certifications', 1)
                ->where('attentionCounts.total', 3));

        $this->actingAs($ownerB)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('attentionCounts.overdue_tasks', 0)
                ->where('attentionCounts.pending_verifications', 1)
                ->where('attentionCounts.expiring_certifications', 0)
                ->where('attentionCounts.total', 1));
    }
}
