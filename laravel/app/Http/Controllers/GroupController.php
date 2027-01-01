<?php

namespace App\Http\Controllers;

use App\Models\Contact;
use App\Models\Group;
use App\Models\GroupMembership;
use App\Models\Organization;
use App\Support\CsvExport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class GroupController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Group::class);

        $query = Group::query()
            ->withCount('memberships')
            ->when($request->input('search'), function ($q, $search) {
                $pattern = '%'.mb_strtolower($search).'%';
                $q->where(function ($sub) use ($pattern) {
                    $sub->whereRaw('LOWER(name) LIKE ?', [$pattern])
                        ->orWhereRaw('LOWER(COALESCE(description, \'\')) LIKE ?', [$pattern]);
                });
            })
            ->when($request->input('type'), fn ($q, $type) => $q->where('type', $type))
            ->when($request->input('active') !== null && $request->input('active') !== '', function ($q) use ($request) {
                $q->where('is_active', $request->boolean('active'));
            })
            ->orderBy('type')
            ->orderBy('name');

        $typeOptions = collect(Group::TYPE_LABELS)
            ->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])
            ->values()
            ->all();

        return Inertia::render('Groups/Index', [
            'groups' => $query->get()->map(fn (Group $group) => [
                'id' => $group->id,
                'name' => $group->name,
                'slug' => $group->slug,
                'type' => $group->type,
                'type_label' => $group->type_label,
                'description' => $group->description,
                'color' => $group->color,
                'is_active' => $group->is_active,
                'memberships_count' => $group->memberships_count,
            ]),
            'filters' => $request->only(['search', 'type', 'active']),
            'typeOptions' => $typeOptions,
            'colorOptions' => Group::COLORS,
            'userPermissions' => $this->getUserPermissions($request),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', Group::class);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'type' => ['required', 'string', Rule::in(array_keys(Group::TYPE_LABELS))],
            'description' => ['nullable', 'string', 'max:2000'],
            'color' => ['nullable', 'string', Rule::in(Group::COLORS)],
            'is_active' => ['boolean'],
        ]);

        $group = Group::create([
            'jurisdiction_id' => $request->user()->currentTeam->jurisdiction_id,
            'name' => $validated['name'],
            'type' => $validated['type'],
            'description' => $validated['description'] ?? null,
            'color' => $validated['color'] ?? 'indigo',
            'is_active' => $validated['is_active'] ?? true,
        ]);

        return redirect()->route('groups.show', $group)
            ->with('success', "Created {$group->name}.");
    }

    public function show(Request $request, Group $group): Response
    {
        $this->authorize('view', $group);

        $memberships = $group->memberships()
            ->with('member')
            ->get()
            ->map(function (GroupMembership $m) {
                $member = $m->member;
                if (! $member) {
                    return null;
                }

                $isContact = $member instanceof Contact;
                $name = $isContact
                    ? trim(($member->title ? "{$member->title} " : '')."{$member->first_name} {$member->last_name}")
                    : $member->name;

                return [
                    'id' => $m->id,
                    'member_type' => $isContact ? 'contact' : 'organization',
                    'member_type_label' => $isContact ? 'Contact' : 'Organization',
                    'member_id' => $member->id,
                    'name' => $name,
                    'email' => $member->email,
                    'phone' => $member->phone,
                    'url' => $isContact ? route('contacts.show', $member->id) : route('organizations.show', $member->id),
                    'role' => $m->role,
                    'start_date' => $m->start_date?->toDateString(),
                    'end_date' => $m->end_date?->toDateString(),
                    'is_expired' => $m->isExpired(),
                    'notes' => $m->notes,
                ];
            })
            ->filter()
            ->sortBy([['member_type', 'asc'], ['name', 'asc']])
            ->values();

        $typeOptions = collect(Group::TYPE_LABELS)
            ->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])
            ->values()
            ->all();

        return Inertia::render('Groups/Show', [
            'group' => [
                'id' => $group->id,
                'name' => $group->name,
                'type' => $group->type,
                'type_label' => $group->type_label,
                'description' => $group->description,
                'color' => $group->color,
                'is_active' => $group->is_active,
            ],
            'members' => $memberships,
            'organizations' => Organization::query()->orderBy('name')->get(['id', 'name'])
                ->map(fn (Organization $o) => ['id' => $o->id, 'label' => $o->name])->values(),
            'typeOptions' => $typeOptions,
            'colorOptions' => Group::COLORS,
            'userPermissions' => $this->getUserPermissions($request),
        ]);
    }

    public function update(Request $request, Group $group): RedirectResponse
    {
        $this->authorize('update', $group);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'type' => ['required', 'string', Rule::in(array_keys(Group::TYPE_LABELS))],
            'description' => ['nullable', 'string', 'max:2000'],
            'color' => ['nullable', 'string', Rule::in(Group::COLORS)],
            'is_active' => ['boolean'],
        ]);

        $group->update($validated);

        return redirect()->back()->with('success', 'Group updated.');
    }

    public function destroy(Group $group): RedirectResponse
    {
        $this->authorize('delete', $group);

        $group->delete();

        return redirect()->route('groups.index')->with('success', 'Group deleted.');
    }

    public function storeMember(Request $request, Group $group): RedirectResponse
    {
        $this->authorize('update', $group);

        $tenantId = $request->user()->currentTeam->jurisdiction_id;

        $validated = $request->validate([
            'member_type' => ['required', 'string', Rule::in(['contact', 'organization'])],
            'member_id' => ['required', 'uuid'],
            'role' => ['nullable', 'string', 'max:120'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $memberClass = $validated['member_type'] === 'contact' ? Contact::class : Organization::class;
        $exists = $validated['member_type'] === 'contact'
            ? Contact::query()->where('owner_jurisdiction_id', $tenantId)->where('id', $validated['member_id'])->exists()
            : Organization::query()->where('jurisdiction_id', $tenantId)->where('id', $validated['member_id'])->exists();

        abort_unless($exists, 404, 'Member not found in your diocese.');

        GroupMembership::updateOrCreate(
            [
                'group_id' => $group->id,
                'member_type' => $memberClass,
                'member_id' => $validated['member_id'],
            ],
            [
                'role' => ! empty($validated['role']) ? $validated['role'] : null,
                'start_date' => ! empty($validated['start_date']) ? $validated['start_date'] : null,
                'end_date' => ! empty($validated['end_date']) ? $validated['end_date'] : null,
                'notes' => ! empty($validated['notes']) ? $validated['notes'] : null,
            ],
        );

        return redirect()->back()->with('success', 'Added member to '.$group->name.'.');
    }

    public function destroyMember(Group $group, GroupMembership $membership): RedirectResponse
    {
        $this->authorize('update', $group);
        abort_unless($membership->group_id === $group->id, 404);

        $membership->delete();

        return redirect()->back()->with('success', 'Removed member from '.$group->name.'.');
    }

    public function export(Group $group): StreamedResponse
    {
        $this->authorize('view', $group);

        $memberships = $group->memberships()->with('member')->get();
        $filename = Str::slug($group->name ?: 'group').'-roster-'.now()->format('Y-m-d').'.csv';

        $rows = $memberships
            ->filter(fn (GroupMembership $m) => $m->member !== null)
            ->map(function (GroupMembership $m) {
                $member = $m->member;
                $isContact = $member instanceof Contact;
                $name = $isContact
                    ? trim(($member->title ? "{$member->title} " : '')."{$member->first_name} {$member->last_name}")
                    : $member->name;

                return [
                    $isContact ? 'Contact' : 'Organization',
                    $name,
                    $member->email ?? '',
                    $member->phone ?? '',
                    $m->role ?? '',
                    $m->start_date?->toDateString() ?? '',
                    $m->end_date?->toDateString() ?? '',
                    $m->notes ?? '',
                ];
            });

        return CsvExport::stream(
            $filename,
            ['Type', 'Name', 'Email', 'Phone', 'Group Role', 'Start Date', 'End Date', 'Notes'],
            $rows,
        );
    }

    private function getUserPermissions(Request $request): array
    {
        $team = $request->user()->currentTeam;

        return [
            'canCreate' => $team ? $request->user()->hasTeamPermission($team, 'create') : false,
            'canUpdate' => $team ? $request->user()->hasTeamPermission($team, 'update') : false,
            'canDelete' => $team ? $request->user()->hasTeamPermission($team, 'delete') : false,
        ];
    }
}
