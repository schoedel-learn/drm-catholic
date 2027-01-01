<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Contact;
use App\Models\ContactCertification;
use App\Models\Jurisdiction;
use App\Models\User;
use App\Models\VerificationFlag;
use App\Notifications\DiocesanReminderDigestNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class DiocesanReminderDigestTest extends TestCase
{
    use RefreshDatabase;

    private function createDioceseTeam(): array
    {
        $jurisdiction = Jurisdiction::factory()->create();
        $owner = User::factory()->withPersonalTeam()->create(['email' => 'owner-'.$jurisdiction->id.'@example.invalid']);
        $team = $owner->currentTeam;
        $team->forceFill(['jurisdiction_id' => $jurisdiction->id])->save();

        return [$owner->fresh(), $team->fresh(), $jurisdiction];
    }

    public function test_send_reminders_respects_roles_tenant_isolation_and_us_dates(): void
    {
        Notification::fake();

        [$ownerA, $teamA, $dioceseA] = $this->createDioceseTeam();
        $editorA = User::factory()->create(['email' => 'editor-a@example.invalid']);
        $viewerIdleA = User::factory()->create(['email' => 'viewer-idle@example.invalid']);
        $viewerAssignedA = User::factory()->create(['email' => 'viewer-assigned@example.invalid']);
        $teamA->users()->attach($editorA, ['role' => 'editor']);
        $teamA->users()->attach($viewerIdleA, ['role' => 'viewer']);
        $teamA->users()->attach($viewerAssignedA, ['role' => 'viewer']);

        [$ownerB, , $dioceseB] = $this->createDioceseTeam();

        // Diocese A data
        $contactA = Contact::create([
            'owner_jurisdiction_id' => $dioceseA->id,
            'first_name' => 'John',
            'last_name' => 'Vianney',
            'role' => 'Pastor',
        ]);
        $overdueDue = now()->subDays(3)->startOfDay();
        Activity::create([
            'jurisdiction_id' => $dioceseA->id,
            'subject_type' => Contact::class,
            'subject_id' => $contactA->id,
            'type' => Activity::TYPE_TASK,
            'title' => 'Confirm Retreat Speaker',
            'body' => 'Call Fr. Vianney',
            'due_at' => $overdueDue,
            'created_by' => $ownerA->id,
            'assigned_to' => $viewerAssignedA->id,
        ]);
        $expiresAt = now()->addDays(25)->startOfDay();
        ContactCertification::create([
            'jurisdiction_id' => $dioceseA->id,
            'contact_id' => $contactA->id,
            'name' => 'Safe Environment Certificate',
            'issued_at' => now()->subYear()->toDateString(),
            'expires_at' => $expiresAt->toDateString(),
            'status' => ContactCertification::STATUS_ACTIVE,
        ]);
        VerificationFlag::create([
            'jurisdiction_id' => $dioceseA->id,
            'subject_type' => 'contact',
            'subject_id' => $contactA->id,
            'subject_label' => 'John Vianney',
            'field_name' => 'phone',
            'current_value' => '111',
            'suggested_value' => '222',
            'status' => VerificationFlag::STATUS_PENDING,
        ]);

        // Diocese B has NO items — ownerB must NOT be notified
        $this->artisan('drm:send-reminders', ['--days' => 60])
            ->assertSuccessful();

        Notification::assertSentTo($ownerA, DiocesanReminderDigestNotification::class, function (DiocesanReminderDigestNotification $n) use ($ownerA, $dioceseA, $overdueDue, $expiresAt) {
            $mail = $n->toMail($ownerA);
            $lines = implode("\n", $mail->introLines);

            return $n->dioceseName === $dioceseA->name
                && ! $n->personalOnly
                && count($n->overdueTasks) === 1
                && count($n->expiringCertifications) === 1
                && $n->pendingVerificationsCount === 1
                && str_contains($lines, $overdueDue->format('m/d/Y'))
                && str_contains($lines, $expiresAt->format('m/d/Y'))
                && str_contains($lines, 'Confirm Retreat Speaker')
                && str_contains($lines, 'Safe Environment Certificate');
        });

        Notification::assertSentTo($editorA, DiocesanReminderDigestNotification::class, fn ($n) => ! $n->personalOnly);

        Notification::assertNotSentTo($viewerIdleA, DiocesanReminderDigestNotification::class);

        Notification::assertSentTo($viewerAssignedA, DiocesanReminderDigestNotification::class, function (DiocesanReminderDigestNotification $n) {
            return $n->personalOnly
                && count($n->overdueTasks) === 1
                && count($n->expiringCertifications) === 0
                && $n->pendingVerificationsCount === 0;
        });

        Notification::assertNotSentTo($ownerB, DiocesanReminderDigestNotification::class);
    }

    public function test_dry_run_sends_zero_notifications(): void
    {
        Notification::fake();

        [$owner, , $diocese] = $this->createDioceseTeam();
        $contact = Contact::create([
            'owner_jurisdiction_id' => $diocese->id,
            'first_name' => 'Clare',
            'last_name' => 'Assisi',
            'role' => 'Coordinator',
        ]);
        ContactCertification::create([
            'jurisdiction_id' => $diocese->id,
            'contact_id' => $contact->id,
            'name' => 'Basic Catechist',
            'issued_at' => now()->subYear()->toDateString(),
            'expires_at' => now()->addDays(15)->toDateString(),
            'status' => ContactCertification::STATUS_ACTIVE,
        ]);

        $this->artisan('drm:send-reminders', ['--dry-run' => true])
            ->assertSuccessful();

        Notification::assertNothingSent();
    }
}
