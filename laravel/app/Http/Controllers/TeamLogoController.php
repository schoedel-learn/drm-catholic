<?php

namespace App\Http\Controllers;

use App\Models\Team;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class TeamLogoController extends Controller
{
    /**
     * Upload or replace a tenant's diocesan logo.
     */
    public function update(Request $request, Team $team): RedirectResponse
    {
        Gate::authorize('update', $team);

        $request->validate([
            'logo' => ['required', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
        ]);

        if ($team->logo_path) {
            Storage::disk('public')->delete($team->logo_path);
        }

        $path = $request->file('logo')->store('team-logos', 'public');

        $team->forceFill(['logo_path' => $path])->save();

        return redirect()->back()->with('success', 'Diocesan logo updated.');
    }

    /**
     * Remove a tenant's custom logo and revert to the default DRM Catholic logo.
     */
    public function destroy(Team $team): RedirectResponse
    {
        Gate::authorize('update', $team);

        if ($team->logo_path) {
            Storage::disk('public')->delete($team->logo_path);
            $team->forceFill(['logo_path' => null])->save();
        }

        return redirect()->back()->with('success', 'Reverted to the default DRM Catholic logo.');
    }
}
