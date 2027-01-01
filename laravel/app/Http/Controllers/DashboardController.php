<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\CalendarEvent;
use App\Models\Clergy;
use App\Models\Contact;
use App\Models\ContactCertification;
use App\Models\EntityType;
use App\Models\Form;
use App\Models\FormationProgram;
use App\Models\FormSubmission;
use App\Models\LiturgicalCalendarEvent;
use App\Models\Organization;
use App\Scopes\TenantScope;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $jurisdiction = $request->user()->currentTeam?->jurisdiction;

        $metrics = [
            'contacts' => Contact::query()->count(),
            'organizations' => Organization::query()->count(),
            'parishes' => Organization::query()
                ->whereHas('entityType', fn ($q) => $q->where('slug', EntityType::SLUG_PARISH))
                ->count(),
            'clergy' => Clergy::query()
                ->whereHas('contact')
                ->where('status', Clergy::STATUS_ACTIVE)
                ->count(),
            'forms' => Form::query()->where('is_active', true)->count(),
            'submissions' => FormSubmission::query()
                ->whereHas('form')
                ->count(),
        ];

        $todayEvent = LiturgicalCalendarEvent::getToday();
        $upcomingLiturgy = LiturgicalCalendarEvent::getUpcoming(3)
            ->map(fn (LiturgicalCalendarEvent $event) => $event->toTodayCard())
            ->values();

        $upcomingEvents = CalendarEvent::query()
            ->upcoming(5)
            ->get()
            ->map(fn (CalendarEvent $event) => [
                'id' => $event->id,
                'title' => $event->title,
                'start_at' => $event->all_day
                    ? $event->start_at->toDateString()
                    : $event->start_at->toIso8601String(),
                'all_day' => $event->all_day,
                'location' => $event->location,
                'category' => $event->category,
                'color' => $event->color ?? (CalendarEvent::CATEGORY_COLORS[$event->category] ?? '#4F46E5'),
            ]);

        $rawTasks = Activity::query()
            ->with(['subject', 'assignee:id,name'])
            ->openTasks()
            ->limit(6)
            ->get();

        // Batch-load Clergy contacts and any external Holy See orgs to eliminate N+1 queries
        $clergySubjects = $rawTasks->pluck('subject')->filter(fn ($s) => $s instanceof Clergy);
        if ($clergySubjects->isNotEmpty()) {
            (new \Illuminate\Database\Eloquent\Collection($clergySubjects->all()))
                ->loadMissing('contact:id,title,first_name,last_name');
        }

        $missingOrgIds = $rawTasks
            ->filter(fn (Activity $t) => ! $t->subject && $t->subject_type === Organization::class && $t->subject_id)
            ->pluck('subject_id')
            ->unique()
            ->values()
            ->all();

        $externalOrgs = empty($missingOrgIds)
            ? collect()
            : Organization::withoutGlobalScope(TenantScope::class)
                ->with('jurisdiction:id,type,is_external')
                ->whereIn('id', $missingOrgIds)
                ->get()
                ->keyBy('id');

        $openTasks = $rawTasks->map(function (Activity $task) use ($externalOrgs) {
            $subject = $task->subject;
            $subjectLabel = 'Constituent';
            $subjectUrl = null;

            if ($subject instanceof Contact) {
                $subjectLabel = trim(($subject->title ? "{$subject->title} " : '')."{$subject->first_name} {$subject->last_name}");
                $subjectUrl = route('contacts.show', $subject->id);
            } elseif ($subject instanceof Organization) {
                $subjectLabel = $subject->name;
                $subjectUrl = route('organizations.show', $subject->id);
            } elseif ($subject instanceof Clergy) {
                $subjectLabel = trim(($subject->contact?->title ? "{$subject->contact->title} " : '')."{$subject->contact?->first_name} {$subject->contact?->last_name}");
                $subjectUrl = route('clergy.show', $subject->id);
            } elseif (! $subject && $task->subject_type === Organization::class) {
                $externalOrg = $externalOrgs->get($task->subject_id);
                if ($externalOrg?->jurisdiction?->type === 'holy_see' && $externalOrg->jurisdiction->is_external) {
                    $subjectLabel = $externalOrg->name;
                    $subjectUrl = route('holy-see.show', $externalOrg->id);
                }
            }

            return [
                'id' => $task->id,
                'title' => $task->title ?: $task->body,
                'due_at' => $task->due_at?->toIso8601String(),
                'is_overdue' => $task->due_at !== null && $task->due_at->isPast(),
                'subject_label' => $subjectLabel,
                'subject_url' => $subjectUrl,
            ];
        });

        $today = now()->toDateString();
        $soonEnd = now()->addDays(60)->endOfDay()->toDateTimeString();

        $certAgg = ContactCertification::query()
            ->selectRaw(
                'SUM(CASE WHEN status = ? AND (expires_at IS NULL OR expires_at >= ?) THEN 1 ELSE 0 END) as active_certifications, '.
                'SUM(CASE WHEN status = ? AND expires_at IS NOT NULL AND expires_at >= ? AND expires_at <= ? THEN 1 ELSE 0 END) as expiring_soon',
                [
                    ContactCertification::STATUS_ACTIVE, $today,
                    ContactCertification::STATUS_ACTIVE, $today, $soonEnd,
                ],
            )
            ->first();

        $formationStats = [
            'programs' => FormationProgram::query()->where('is_active', true)->count(),
            'active_certifications' => (int) ($certAgg->active_certifications ?? 0),
            'expiring_soon' => (int) ($certAgg->expiring_soon ?? 0),
        ];

        return Inertia::render('Dashboard', [
            'diocese' => $jurisdiction ? [
                'name' => $jurisdiction->name,
                'city' => $jurisdiction->city,
                'state' => $jurisdiction->state,
                'bishop' => $jurisdiction->bishop,
            ] : null,
            'metrics' => $metrics,
            'formationStats' => $formationStats,
            'todayLiturgy' => $todayEvent ? $todayEvent->toTodayCard() : null,
            'upcomingLiturgy' => $upcomingLiturgy,
            'upcomingEvents' => $upcomingEvents,
            'openTasks' => $openTasks,
        ]);
    }
}
