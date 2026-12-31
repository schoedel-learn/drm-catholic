<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Contact;
use App\Models\Jurisdiction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ActivityTimelineTest extends TestCase
{
    use RefreshDatabase;

    private function createTenantUser(): array
    {
        $jurisdiction = Jurisdiction::factory()->create();
        $user = User::factory()->withPersonalTeam()->create();
        $user->currentTeam->forceFill(['jurisdiction_id' => $jurisdiction->id])->save();
        $user->refresh();

        return [$user, $jurisdiction];
    }

    public function test_user_can_log_activity_and_task_on_contact(): void
    {
        [$user, $jurisdiction] = $this->createTenantUser();
        $this->actingAs($user);

        $contact = Contact::create([
            'jurisdiction_id' => $jurisdiction->id,
            'first_name' => 'Maria',
            'last_name' => 'Santos',
            'role' => 'Parish Secretary',
        ]);

        $response = $this->post(route('activities.store'), [
            'subject_type' => 'contact',
            'subject_id' => $contact->id,
            'type' => 'call',
            'title' => 'Confirmed diocesan workshop attendance',
            'body' => 'Spoke with Maria; 4 parish catechists will attend.',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('activities', [
            'subject_type' => Contact::class,
            'subject_id' => $contact->id,
            'type' => 'call',
            'jurisdiction_id' => $jurisdiction->id,
            'created_by' => $user->id,
        ]);

        // Task creation, completion toggle, pin toggle, delete
        $this->actingAs($user)->post(route('activities.store'), [
            'subject_type' => 'contact',
            'subject_id' => $contact->id,
            'type' => 'task',
            'title' => 'Send roster confirmation',
            'body' => 'Email final PDF roster.',
            'due_at' => now()->addDays(2)->toDateString(),
        ])->assertRedirect();

        $task = Activity::where('type', 'task')->firstOrFail();
        $this->assertNull($task->completed_at);

        $this->actingAs($user)->patch(route('activities.update', $task), [
            'completed' => true,
            'is_pinned' => true,
        ])->assertRedirect();

        $task->refresh();
        $this->assertNotNull($task->completed_at);
        $this->assertTrue($task->is_pinned);

        $this->actingAs($user)->delete(route('activities.destroy', $task))->assertRedirect();
        $this->assertDatabaseMissing('activities', ['id' => $task->id]);
    }

    public function test_activities_are_strictly_tenant_scoped(): void
    {
        [$userA, $jurisdictionA] = $this->createTenantUser();
        [$userB, $jurisdictionB] = $this->createTenantUser();

        $contactA = Contact::create([
            'jurisdiction_id' => $jurisdictionA->id,
            'first_name' => 'John',
            'last_name' => 'Doe',
            'role' => 'Contact',
        ]);

        $activityA = Activity::create([
            'jurisdiction_id' => $jurisdictionA->id,
            'subject_type' => Contact::class,
            'subject_id' => $contactA->id,
            'type' => 'note',
            'body' => 'Confidential chancery note',
            'created_by' => $userA->id,
        ]);

        // User B cannot update or delete User A's activity
        $this->actingAs($userB)
            ->patch(route('activities.update', $activityA), ['is_pinned' => true])
            ->assertNotFound();

        $this->actingAs($userB)
            ->delete(route('activities.destroy', $activityA))
            ->assertNotFound();
    }
}
