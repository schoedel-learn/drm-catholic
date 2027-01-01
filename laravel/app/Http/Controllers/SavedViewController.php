<?php

namespace App\Http\Controllers;

use App\Models\SavedView;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SavedViewController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $team = $user->currentTeam;
        abort_unless($team && $user->hasTeamPermission($team, 'read') && $team->jurisdiction_id, 403);

        $validated = $request->validate([
            'entity_type' => ['required', 'string', Rule::in(SavedView::ENTITY_TYPES)],
            'name' => ['required', 'string', 'max:120'],
            'filters' => ['nullable', 'array'],
            'is_shared' => ['boolean'],
        ]);

        $canShare = $user->hasTeamPermission($team, 'create') || $user->hasTeamPermission($team, 'update');
        $isShared = $canShare && (bool) ($validated['is_shared'] ?? true);

        SavedView::create([
            'jurisdiction_id' => $team->jurisdiction_id,
            'created_by' => $user->id,
            'entity_type' => $validated['entity_type'],
            'name' => trim($validated['name']),
            'filters' => $validated['filters'] ?? [],
            'is_shared' => $isShared,
        ]);

        return redirect()->back()->with('success', "Saved view \"{$validated['name']}\".");
    }

    public function destroy(Request $request, SavedView $savedView): RedirectResponse
    {
        $user = $request->user();
        $team = $user->currentTeam;
        $isOwner = $savedView->created_by === $user->id;
        $canManage = $team && ($user->hasTeamPermission($team, 'update') || $user->hasTeamPermission($team, 'delete'));

        abort_unless($isOwner || $canManage, 403);

        $savedView->delete();

        return redirect()->back()->with('success', 'Saved view removed.');
    }
}
