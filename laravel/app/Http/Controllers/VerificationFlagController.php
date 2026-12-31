<?php

namespace App\Http\Controllers;

use App\Models\VerificationFlag;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class VerificationFlagController extends Controller
{
    public function index(Request $request): Response
    {
        $status = $request->input('status', VerificationFlag::STATUS_PENDING);
        if (! in_array($status, [
            VerificationFlag::STATUS_PENDING,
            VerificationFlag::STATUS_APPROVED,
            VerificationFlag::STATUS_DISMISSED,
        ], true)) {
            $status = VerificationFlag::STATUS_PENDING;
        }

        $flags = VerificationFlag::query()
            ->with(['reviewer:id,name'])
            ->where('status', $status)
            ->when($request->input('search'), function ($q, $search) {
                $pattern = '%'.mb_strtolower($search).'%';
                $q->where(function ($sub) use ($pattern) {
                    $sub->whereRaw('LOWER(COALESCE(subject_label, \'\')) LIKE ?', [$pattern])
                        ->orWhereRaw('LOWER(field_name) LIKE ?', [$pattern])
                        ->orWhereRaw('LOWER(COALESCE(suggested_value, \'\')) LIKE ?', [$pattern]);
                });
            })
            ->orderByDesc('created_at')
            ->paginate(25)
            ->withQueryString();

        $team = $request->user()->currentTeam;

        return Inertia::render('Verifications/Index', [
            'flags' => $flags,
            'status' => $status,
            'filters' => $request->only(['search']),
            'counts' => [
                'pending' => VerificationFlag::pending()->count(),
                'approved' => VerificationFlag::approved()->count(),
                'dismissed' => VerificationFlag::dismissed()->count(),
            ],
            'userPermissions' => [
                'canUpdate' => $team ? $request->user()->hasTeamPermission($team, 'update') : false,
            ],
        ]);
    }

    public function approve(Request $request, VerificationFlag $flag): RedirectResponse
    {
        $team = $request->user()->currentTeam;
        abort_unless($team && $request->user()->hasTeamPermission($team, 'update'), 403);
        abort_unless($flag->status === VerificationFlag::STATUS_PENDING, 422, 'Only pending flags can be approved.');

        $flag->approveAndApply($request->user());

        return redirect()->back()->with('success', "Approved and updated {$flag->field_name} for {$flag->subject_label}.");
    }

    public function dismiss(Request $request, VerificationFlag $flag): RedirectResponse
    {
        $team = $request->user()->currentTeam;
        abort_unless($team && $request->user()->hasTeamPermission($team, 'update'), 403);
        abort_unless($flag->status === VerificationFlag::STATUS_PENDING, 422, 'Only pending flags can be dismissed.');

        $flag->dismiss($request->user());

        return redirect()->back()->with('success', "Dismissed flag for {$flag->subject_label}.");
    }
}
