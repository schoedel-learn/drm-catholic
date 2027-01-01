<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Clergy;
use App\Models\Contact;
use App\Models\Organization;
use App\Scopes\TenantScope;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TaskController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Activity::class);

        $user = $request->user();
        $team = $user->currentTeam;
        $view = $request->input('view', 'all_open');
        $allowedViews = ['all_open', 'my_open', 'overdue', 'due_this_week', 'completed'];
        if (! in_array($view, $allowedViews, true)) {
            $view = 'all_open';
        }

        $baseQuery = fn () => Activity::query()->where('type', Activity::TYPE_TASK);

        $now = now()->toDateTimeString();
        $weekStart = now()->startOfDay()->toDateTimeString();
        $weekEnd = now()->addDays(7)->endOfDay()->toDateTimeString();

        $aggregates = Activity::query()
            ->where('type', Activity::TYPE_TASK)
            ->selectRaw(
                'SUM(CASE WHEN completed_at IS NULL THEN 1 ELSE 0 END) as all_open, '.
                'SUM(CASE WHEN completed_at IS NULL AND (assigned_to = ? OR (assigned_to IS NULL AND created_by = ?)) THEN 1 ELSE 0 END) as my_open, '.
                'SUM(CASE WHEN completed_at IS NULL AND due_at IS NOT NULL AND due_at < ? THEN 1 ELSE 0 END) as overdue, '.
                'SUM(CASE WHEN completed_at IS NULL AND due_at IS NOT NULL AND due_at >= ? AND due_at <= ? THEN 1 ELSE 0 END) as due_this_week, '.
                'SUM(CASE WHEN completed_at IS NOT NULL THEN 1 ELSE 0 END) as completed',
                [$user->id, $user->id, $now, $weekStart, $weekEnd],
            )
            ->first();

        $counts = [
            'all_open' => (int) ($aggregates->all_open ?? 0),
            'my_open' => (int) ($aggregates->my_open ?? 0),
            'overdue' => (int) ($aggregates->overdue ?? 0),
            'due_this_week' => (int) ($aggregates->due_this_week ?? 0),
            'completed' => (int) ($aggregates->completed ?? 0),
        ];

        $query = $baseQuery()->with(['subject', 'creator:id,name', 'assignee:id,name']);

        match ($view) {
            'my_open' => $query->whereNull('completed_at')->where(function ($q) use ($user) {
                $q->where('assigned_to', $user->id)
                    ->orWhere(fn ($sub) => $sub->whereNull('assigned_to')->where('created_by', $user->id));
            }),
            'overdue' => $query->whereNull('completed_at')->whereNotNull('due_at')->where('due_at', '<', now()),
            'due_this_week' => $query->whereNull('completed_at')->whereNotNull('due_at')->whereBetween('due_at', [now()->startOfDay(), now()->addDays(7)->endOfDay()]),
            'completed' => $query->whereNotNull('completed_at'),
            default => $query->whereNull('completed_at'),
        };

        if ($search = trim((string) $request->input('search', ''))) {
            $pattern = '%'.mb_strtolower($search).'%';
            $query->where(function ($sub) use ($pattern) {
                $sub->whereRaw('LOWER(COALESCE(title, \'\')) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(COALESCE(body, \'\')) LIKE ?', [$pattern]);
            });
        }

        if ($assigneeId = $request->input('assignee_id')) {
            $query->where('assigned_to', (int) $assigneeId);
        }

        if ($view === 'completed') {
            $query->orderByDesc('completed_at');
        } else {
            $query->orderByRaw('CASE WHEN due_at IS NULL THEN 1 ELSE 0 END')
                ->orderBy('due_at')
                ->orderByDesc('created_at');
        }

        $tasks = $query->paginate(20)->withQueryString();
        $tasks->through(function (Activity $task) {
            $subject = $task->subject;
            $subjectLabel = 'Constituent';
            $subjectTypeLabel = 'Record';
            $subjectUrl = null;

            if ($subject instanceof Contact) {
                $subjectLabel = trim(($subject->title ? "{$subject->title} " : '')."{$subject->first_name} {$subject->last_name}");
                $subjectTypeLabel = 'Contact';
                $subjectUrl = route('contacts.show', $subject->id);
            } elseif ($subject instanceof Organization) {
                $subjectLabel = $subject->name;
                $subjectTypeLabel = 'Organization';
                $subjectUrl = route('organizations.show', $subject->id);
            } elseif ($subject instanceof Clergy) {
                $subject->loadMissing('contact:id,title,first_name,last_name');
                $subjectLabel = trim(($subject->contact?->title ? "{$subject->contact->title} " : '')."{$subject->contact?->first_name} {$subject->contact?->last_name}");
                $subjectTypeLabel = 'Clergy';
                $subjectUrl = route('clergy.show', $subject->id);
            } elseif (! $subject && $task->subject_type === Organization::class) {
                $externalOrg = Organization::withoutGlobalScope(TenantScope::class)
                    ->with('jurisdiction:id,type,is_external')
                    ->find($task->subject_id);
                if ($externalOrg?->jurisdiction?->type === 'holy_see' && $externalOrg->jurisdiction->is_external) {
                    $subjectLabel = $externalOrg->name;
                    $subjectTypeLabel = 'Holy See';
                    $subjectUrl = route('holy-see.show', $externalOrg->id);
                }
            }

            return [
                'id' => $task->id,
                'title' => $task->title,
                'body' => $task->body,
                'due_at' => $task->due_at?->toIso8601String(),
                'completed_at' => $task->completed_at?->toIso8601String(),
                'is_overdue' => $task->completed_at === null && $task->due_at !== null && $task->due_at->isPast(),
                'is_pinned' => (bool) $task->is_pinned,
                'creator_name' => $task->creator?->name,
                'assignee_name' => $task->assignee?->name,
                'assigned_to' => $task->assigned_to,
                'subject_label' => $subjectLabel,
                'subject_type_label' => $subjectTypeLabel,
                'subject_url' => $subjectUrl,
            ];
        });

        $teamMembers = $team
            ? $team->allUsers()->map(fn ($u) => ['id' => $u->id, 'name' => $u->name])->values()->all()
            : [];

        $quickSubjects = [
            'contact' => Contact::query()->orderBy('last_name')->orderBy('first_name')->limit(50)->get(['id', 'title', 'first_name', 'last_name'])
                ->map(fn (Contact $c) => ['id' => $c->id, 'label' => trim(($c->title ? "{$c->title} " : '')."{$c->first_name} {$c->last_name}")])->values()->all(),
            'organization' => Organization::query()->orderBy('name')->limit(50)->get(['id', 'name'])
                ->map(fn (Organization $o) => ['id' => $o->id, 'label' => $o->name])->values()->all(),
            'clergy' => Clergy::query()->whereHas('contact')->with('contact:id,title,first_name,last_name')->limit(50)->get()
                ->map(fn (Clergy $cl) => ['id' => $cl->id, 'label' => trim(($cl->contact?->title ? "{$cl->contact->title} " : '')."{$cl->contact?->first_name} {$cl->contact?->last_name}")])->values()->all(),
        ];

        return Inertia::render('Tasks/Index', [
            'tasks' => $tasks,
            'view' => $view,
            'filters' => $request->only(['search', 'assignee_id']),
            'counts' => $counts,
            'teamMembers' => $teamMembers,
            'quickSubjects' => $quickSubjects,
            'userPermissions' => [
                'canCreate' => $team ? $user->hasTeamPermission($team, 'create') : false,
                'canUpdate' => $team ? $user->hasTeamPermission($team, 'update') : false,
                'canDelete' => $team ? $user->hasTeamPermission($team, 'delete') : false,
            ],
        ]);
    }
}
