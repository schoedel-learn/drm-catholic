<?php

namespace App\Console\Commands;

use App\Models\Activity;
use App\Models\Clergy;
use App\Models\Contact;
use App\Models\ContactCertification;
use App\Models\Organization;
use App\Models\Team;
use App\Models\User;
use App\Models\VerificationFlag;
use App\Notifications\DiocesanReminderDigestNotification;
use App\Scopes\TenantScope;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;

class SendDiocesanReminders extends Command
{
    protected $signature = 'drm:send-reminders
        {--days=60 : Lookahead window in days for expiring certifications}
        {--team= : Limit to a single team ID}
        {--dry-run : Preview digests without sending notifications}';

    protected $description = 'Send daily email digests for expiring certifications, overdue tasks, and pending verifications per diocese.';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $dryRun = (bool) $this->option('dry-run');
        $teamIdFilter = $this->option('team');

        $teamsQuery = Team::query()
            ->whereNotNull('jurisdiction_id')
            ->with(['jurisdiction:id,name', 'owner', 'users']);

        if ($teamIdFilter !== null && $teamIdFilter !== '') {
            $teamsQuery->where('id', (int) $teamIdFilter);
        }

        $teams = $teamsQuery->get();
        if ($teams->isEmpty()) {
            $this->info('No diocesan teams found matching criteria.');

            return self::SUCCESS;
        }

        $today = now()->toDateString();
        $cutoffEnd = now()->addDays($days)->endOfDay()->toDateTimeString();
        $todayStart = now()->startOfDay();
        $totalSent = 0;

        foreach ($teams as $team) {
            $tenantId = (string) $team->jurisdiction_id;
            $dioceseName = $team->jurisdiction?->name ?: $team->name;

            $rawOverdueTasks = Activity::withoutGlobalScope(TenantScope::class)
                ->where('jurisdiction_id', $tenantId)
                ->where('type', Activity::TYPE_TASK)
                ->whereNull('completed_at')
                ->whereNotNull('due_at')
                ->where('due_at', '<', now())
                ->with(['subject', 'assignee:id,name'])
                ->orderBy('due_at')
                ->get();

            // Batch-load Clergy contact names to avoid N+1
            $clergySubjects = $rawOverdueTasks->pluck('subject')->filter(fn ($s) => $s instanceof Clergy);
            if ($clergySubjects->isNotEmpty()) {
                (new EloquentCollection($clergySubjects->all()))
                    ->loadMissing('contact:id,title,first_name,last_name');
            }

            $overdueTasks = $rawOverdueTasks->map(function (Activity $task) {
                $subject = $task->subject;
                $subjectLabel = 'Record';

                if ($subject instanceof Contact) {
                    $subjectLabel = trim(($subject->title ? "{$subject->title} " : '')."{$subject->first_name} {$subject->last_name}");
                } elseif ($subject instanceof Organization) {
                    $subjectLabel = $subject->name;
                } elseif ($subject instanceof Clergy) {
                    $subjectLabel = trim(($subject->contact?->title ? "{$subject->contact->title} " : '')."{$subject->contact?->first_name} {$subject->contact?->last_name}");
                }

                return [
                    'title' => $task->title ?: $task->body,
                    'subject_label' => $subjectLabel,
                    'assignee_id' => $task->assigned_to,
                    'assignee_name' => $task->assignee?->name,
                    'due_date' => $task->due_at?->format('m/d/Y') ?? '',
                ];
            })->values()->all();

            $expiringCertifications = ContactCertification::withoutGlobalScope(TenantScope::class)
                ->where('jurisdiction_id', $tenantId)
                ->where('status', ContactCertification::STATUS_ACTIVE)
                ->whereNotNull('expires_at')
                ->where('expires_at', '>=', $today)
                ->where('expires_at', '<=', $cutoffEnd)
                ->with(['contact:id,title,first_name,last_name'])
                ->orderBy('expires_at')
                ->get()
                ->map(function (ContactCertification $cert) use ($todayStart) {
                    $contactName = $cert->contact
                        ? trim(($cert->contact->title ? "{$cert->contact->title} " : '')."{$cert->contact->first_name} {$cert->contact->last_name}")
                        : 'Unknown Contact';
                    $expiresDate = Carbon::parse($cert->expires_at);

                    return [
                        'contact_name' => $contactName,
                        'name' => $cert->name,
                        'expires_date' => $expiresDate->format('m/d/Y'),
                        'days_remaining' => max(0, (int) $todayStart->diffInDays($expiresDate->copy()->startOfDay(), false)),
                    ];
                })->values()->all();

            $pendingVerificationsCount = VerificationFlag::query()
                ->where('jurisdiction_id', $tenantId)
                ->where('status', VerificationFlag::STATUS_PENDING)
                ->count();

            $teamItemTotal = count($overdueTasks) + count($expiringCertifications) + $pendingVerificationsCount;

            $this->line(sprintf(
                '%s: %d overdue task(s), %d expiring cert(s) (%dd), %d pending verification(s)',
                $dioceseName,
                count($overdueTasks),
                count($expiringCertifications),
                $days,
                $pendingVerificationsCount,
            ));

            if ($teamItemTotal === 0) {
                continue;
            }

            // Collect unique team members (owner + attached users)
            $members = collect([$team->owner])
                ->merge($team->users)
                ->filter(fn ($u) => $u instanceof User && ! empty($u->email))
                ->unique('id')
                ->values();

            $publicOverdueTasks = array_map(fn (array $t) => [
                'title' => $t['title'],
                'subject_label' => $t['subject_label'],
                'assignee_name' => $t['assignee_name'],
                'due_date' => $t['due_date'],
            ], $overdueTasks);

            foreach ($members as $member) {
                $isCoordinator = $member->ownsTeam($team) || $member->hasTeamPermission($team, 'update');

                if ($isCoordinator) {
                    $notification = new DiocesanReminderDigestNotification(
                        dioceseName: $dioceseName,
                        overdueTasks: $publicOverdueTasks,
                        expiringCertifications: $expiringCertifications,
                        pendingVerificationsCount: $pendingVerificationsCount,
                        windowDays: $days,
                        personalOnly: false,
                    );
                } else {
                    $assignedTasks = array_values(array_map(
                        fn (array $t) => [
                            'title' => $t['title'],
                            'subject_label' => $t['subject_label'],
                            'assignee_name' => $t['assignee_name'],
                            'due_date' => $t['due_date'],
                        ],
                        array_filter($overdueTasks, fn (array $t) => (int) ($t['assignee_id'] ?? 0) === (int) $member->id),
                    ));

                    if (empty($assignedTasks)) {
                        continue;
                    }

                    $notification = new DiocesanReminderDigestNotification(
                        dioceseName: $dioceseName,
                        overdueTasks: $assignedTasks,
                        expiringCertifications: [],
                        pendingVerificationsCount: 0,
                        windowDays: $days,
                        personalOnly: true,
                    );
                }

                if ($dryRun) {
                    $scopeLabel = $isCoordinator ? 'full digest' : 'assigned tasks only';
                    $this->line("  [DRY RUN] Would notify {$member->email} ({$scopeLabel})");
                } else {
                    $member->notify($notification);
                }
                $totalSent++;
            }
        }

        $this->info($dryRun
            ? "Dry run complete. {$totalSent} digest notification(s) would be sent."
            : "Reminder dispatch complete. Sent {$totalSent} digest notification(s).");

        return self::SUCCESS;
    }
}
