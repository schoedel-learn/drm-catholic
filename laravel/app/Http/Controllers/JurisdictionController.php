<?php

namespace App\Http\Controllers;

use App\Models\Jurisdiction;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class JurisdictionController extends Controller
{
    public function index(Request $request): Response
    {
        $jurisdictions = Jurisdiction::query()
            ->when($request->input('region'), fn ($q, $region) => $q->inRegion($region))
            ->when($request->input('type'), fn ($q, $type) => $q->where('type', $type))
            ->when($request->input('search'), function ($q, $search) {
                $pattern = '%'.mb_strtolower($search).'%';
                $q->where(function ($sub) use ($pattern) {
                    $sub->whereRaw('LOWER(name) LIKE ?', [$pattern])
                        ->orWhereRaw('LOWER(city) LIKE ?', [$pattern])
                        ->orWhereRaw('LOWER(state) LIKE ?', [$pattern])
                        ->orWhereRaw('LOWER(province) LIKE ?', [$pattern])
                        ->orWhereRaw('LOWER(COALESCE(bishop, \'\')) LIKE ?', [$pattern]);
                });
            })
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        $regions = Jurisdiction::query()
            ->whereNotNull('region')
            ->distinct()
            ->orderBy('region')
            ->pluck('region')
            ->all();

        $team = $request->user()->currentTeam;

        return Inertia::render('Jurisdictions/Index', [
            'jurisdictions' => $jurisdictions,
            'regions' => $regions,
            'filters' => $request->only(['search', 'region', 'type']),
            'counts' => [
                'total' => Jurisdiction::count(),
                'archdiocese' => Jurisdiction::where('type', 'archdiocese')->count(),
                'diocese' => Jurisdiction::where('type', 'diocese')->count(),
                'archeparchy' => Jurisdiction::where('type', 'archeparchy')->count(),
                'eparchy' => Jurisdiction::where('type', 'eparchy')->count(),
            ],
            'userPermissions' => [
                'canUpdate' => $team ? $request->user()->hasTeamPermission($team, 'update') : false,
            ],
        ]);
    }

    public function update(Request $request, Jurisdiction $jurisdiction): RedirectResponse
    {
        $team = $request->user()->currentTeam;
        abort_unless($team && $request->user()->hasTeamPermission($team, 'update'), 403);

        $validated = $request->validate([
            'bishop' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'secondary_email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'secondary_phone' => ['nullable', 'string', 'max:40'],
            'website' => ['nullable', 'url', 'max:255'],
            'city' => ['required', 'string', 'max:255'],
            'state' => ['required', 'string', 'max:20'],
            'address' => ['nullable', 'array'],
            'address.street' => ['nullable', 'string', 'max:255'],
            'address.street2' => ['nullable', 'string', 'max:255'],
            'address.city' => ['nullable', 'string', 'max:255'],
            'address.state' => ['nullable', 'string', 'max:20'],
            'address.zip' => ['nullable', 'string', 'max:20'],
        ]);

        $jurisdiction->update($validated);

        return redirect()->back()->with('success', "Updated {$jurisdiction->name}.");
    }
}
