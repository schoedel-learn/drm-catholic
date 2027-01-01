<?php

namespace App\Http\Controllers;

use App\Models\Team;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class TeamAiSettingsController extends Controller
{
    /**
     * Enable or disable optional AI assistance for a diocesan tenant.
     */
    public function update(Request $request, Team $team): RedirectResponse
    {
        Gate::authorize('update', $team);

        $validated = $request->validate([
            'ai_enabled' => ['required', 'boolean'],
        ]);

        $enabled = (bool) $validated['ai_enabled'];

        $team->forceFill(['ai_enabled' => $enabled])->save();

        return redirect()->back()->with(
            'success',
            $enabled
                ? 'Optional AI assistance enabled for this diocese.'
                : 'AI assistance disabled. All imports will be processed strictly locally.'
        );
    }
}
