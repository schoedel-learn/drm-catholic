<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Organization;
use App\Scopes\TenantScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ActivityController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', Activity::class);

        $allowedSubjects = [...array_keys(Activity::SUBJECT_MAP), 'holy_see_org'];

        $validated = $request->validate([
            'subject_type' => ['required', 'string', Rule::in($allowedSubjects)],
            'subject_id' => ['required', 'string', 'max:64'],
            'type' => ['required', 'string', Rule::in(Activity::TYPES)],
            'title' => ['nullable', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:10000'],
            'occurred_at' => ['nullable', 'date'],
            'due_at' => ['nullable', 'date'],
            'assigned_to' => ['nullable', 'integer', 'exists:users,id'],
            'is_pinned' => ['boolean'],
        ]);

        if ($validated['subject_type'] === 'holy_see_org') {
            $subject = Organization::withoutGlobalScope(TenantScope::class)
                ->whereHas('jurisdiction', fn ($q) => $q->where('type', 'holy_see')->where('is_external', true))
                ->findOrFail($validated['subject_id']);
            $subjectClass = Organization::class;
        } else {
            $subjectClass = Activity::SUBJECT_MAP[$validated['subject_type']];
            $subject = $subjectClass::query()->findOrFail($validated['subject_id']);
        }

        $assignedTo = null;
        if ($validated['type'] === Activity::TYPE_TASK && ! empty($validated['assigned_to'])) {
            $team = $request->user()->currentTeam;
            $isTeamMember = $team && $team->allUsers()->contains('id', (int) $validated['assigned_to']);
            abort_unless($isTeamMember, 403, 'Tasks can only be assigned to members of your current diocese team.');
            $assignedTo = (int) $validated['assigned_to'];
        }

        Activity::create([
            'subject_type' => $subjectClass,
            'subject_id' => $subject->id,
            'type' => $validated['type'],
            'title' => $validated['title'] ?: null,
            'body' => $validated['body'],
            'occurred_at' => $validated['occurred_at'] ?? now(),
            'due_at' => $validated['type'] === Activity::TYPE_TASK ? ($validated['due_at'] ?? null) : null,
            'is_pinned' => $validated['is_pinned'] ?? false,
            'created_by' => $request->user()->id,
            'assigned_to' => $assignedTo,
        ]);

        return redirect()->back()->with('success', 'Timeline entry saved.');
    }

    public function update(Request $request, Activity $activity): RedirectResponse
    {
        $this->authorize('update', $activity);

        $validated = $request->validate([
            'title' => ['sometimes', 'nullable', 'string', 'max:255'],
            'body' => ['sometimes', 'required', 'string', 'max:10000'],
            'is_pinned' => ['sometimes', 'boolean'],
            'completed' => ['sometimes', 'boolean'],
            'due_at' => ['sometimes', 'nullable', 'date'],
            'assigned_to' => ['sometimes', 'nullable', 'integer', 'exists:users,id'],
        ]);

        if (array_key_exists('completed', $validated)) {
            $activity->completed_at = $validated['completed'] ? now() : null;
            unset($validated['completed']);
        }

        if (array_key_exists('assigned_to', $validated)) {
            if ($activity->type === Activity::TYPE_TASK && ! empty($validated['assigned_to'])) {
                $team = $request->user()->currentTeam;
                $isTeamMember = $team && $team->allUsers()->contains('id', (int) $validated['assigned_to']);
                abort_unless($isTeamMember, 403, 'Tasks can only be assigned to members of your current diocese team.');
                $validated['assigned_to'] = (int) $validated['assigned_to'];
            } else {
                $validated['assigned_to'] = null;
            }
        }

        $activity->fill($validated);
        $activity->save();

        return redirect()->back()->with('success', 'Timeline entry updated.');
    }

    public function destroy(Activity $activity): RedirectResponse
    {
        $this->authorize('delete', $activity);

        $activity->delete();

        return redirect()->back()->with('success', 'Timeline entry deleted.');
    }
}
