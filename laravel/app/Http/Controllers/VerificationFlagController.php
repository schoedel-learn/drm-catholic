<?php

namespace App\Http\Controllers;

use App\Models\CustomField;
use App\Models\Organization;
use App\Models\RoleDefinition;
use App\Models\VerificationFlag;
use App\Support\FormFieldLabels;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class VerificationFlagController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', VerificationFlag::class);

        $team = $request->user()->currentTeam;
        $tenantId = $team?->jurisdiction_id;

        $status = $request->input('status', VerificationFlag::STATUS_PENDING);
        if (! in_array($status, [
            VerificationFlag::STATUS_PENDING,
            VerificationFlag::STATUS_APPROVED,
            VerificationFlag::STATUS_DISMISSED,
        ], true)) {
            $status = VerificationFlag::STATUS_PENDING;
        }

        $baseQuery = fn () => VerificationFlag::query()
            ->when(
                $tenantId,
                fn ($q) => $q->where('jurisdiction_id', $tenantId),
                fn ($q) => $q->whereRaw('1 = 0'),
            );

        $flags = $baseQuery()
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

        $customFieldLabels = $tenantId
            ? CustomField::withoutGlobalScopes()
                ->where('jurisdiction_id', $tenantId)
                ->get(['entity_type', 'key', 'label'])
                ->mapWithKeys(fn (CustomField $field) => ["{$field->entity_type}:{$field->key}" => $field->label])
            : collect();

        $orgIds = [];
        $roleIds = [];
        foreach ($flags->items() as $flag) {
            if ($flag->field_name === 'organization_id') {
                if (Str::isUuid((string) $flag->current_value)) {
                    $orgIds[] = $flag->current_value;
                }
                if (Str::isUuid((string) $flag->suggested_value)) {
                    $orgIds[] = $flag->suggested_value;
                }
            }
            if ($flag->field_name === 'role_definition_id') {
                foreach ([$flag->current_value, $flag->suggested_value] as $raw) {
                    if (! is_string($raw)) {
                        continue;
                    }
                    $trimmed = trim($raw);
                    if (str_starts_with($trimmed, '[')) {
                        $decoded = json_decode($trimmed, true);
                        if (is_array($decoded)) {
                            foreach ($decoded as $rid) {
                                if (is_string($rid) && Str::isUuid($rid)) {
                                    $roleIds[] = $rid;
                                }
                            }
                        }
                    } elseif (Str::isUuid($trimmed)) {
                        $roleIds[] = $trimmed;
                    }
                }
            }
        }

        $orgNames = ($tenantId && ! empty($orgIds))
            ? Organization::withoutGlobalScopes()
                ->where('jurisdiction_id', $tenantId)
                ->whereIn('id', array_unique($orgIds))
                ->pluck('name', 'id')
                ->all()
            : [];

        $roleNames = ($tenantId && ! empty($roleIds))
            ? RoleDefinition::query()
                ->forJurisdiction($tenantId)
                ->whereIn('id', array_unique($roleIds))
                ->pluck('common_name', 'id')
                ->all()
            : [];

        $flags->through(function (VerificationFlag $flag) use ($customFieldLabels, $orgNames, $roleNames) {
            if (str_starts_with($flag->field_name, 'custom:')) {
                $key = substr($flag->field_name, 7);
                $displayFieldName = $customFieldLabels->get("{$flag->subject_type}:{$key}")
                    ?? Str::headline($key);
            } else {
                $displayFieldName = FormFieldLabels::STANDARD[$flag->field_name]
                    ?? Str::headline($flag->field_name);
            }

            $formatValue = function (?string $val) use ($flag, $orgNames, $roleNames): ?string {
                if ($val === null || $val === '') {
                    return null;
                }
                if ($flag->field_name === 'organization_id' && isset($orgNames[$val])) {
                    return $orgNames[$val];
                }
                if ($flag->field_name === 'role_definition_id') {
                    $trimmed = trim($val);
                    if (str_starts_with($trimmed, '[')) {
                        $decoded = json_decode($trimmed, true);
                        if (is_array($decoded)) {
                            return collect($decoded)
                                ->map(fn ($id) => $roleNames[$id] ?? $id)
                                ->unique()
                                ->implode(', ');
                        }
                    }
                    if (isset($roleNames[$val])) {
                        return $roleNames[$val];
                    }
                }
                if ($val === 'true') {
                    return 'Yes';
                }
                if ($val === 'false') {
                    return 'No';
                }

                return $val;
            };

            $flag->setAttribute('display_field_name', $displayFieldName);
            $flag->setAttribute('display_current_value', $formatValue($flag->current_value));
            $flag->setAttribute('display_suggested_value', $formatValue($flag->suggested_value));

            return $flag;
        });

        $agg = $baseQuery()
            ->selectRaw(
                'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as pending, '.
                'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as approved, '.
                'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as dismissed',
                [
                    VerificationFlag::STATUS_PENDING,
                    VerificationFlag::STATUS_APPROVED,
                    VerificationFlag::STATUS_DISMISSED,
                ],
            )
            ->first();

        return Inertia::render('Verifications/Index', [
            'flags' => $flags,
            'status' => $status,
            'filters' => $request->only(['search']),
            'counts' => [
                'pending' => (int) ($agg->pending ?? 0),
                'approved' => (int) ($agg->approved ?? 0),
                'dismissed' => (int) ($agg->dismissed ?? 0),
            ],
            'userPermissions' => [
                'canUpdate' => $team ? $request->user()->hasTeamPermission($team, 'update') : false,
            ],
        ]);
    }

    public function approve(Request $request, VerificationFlag $flag): RedirectResponse
    {
        $team = $request->user()->currentTeam;
        $tenantId = $team?->jurisdiction_id;
        abort_unless($tenantId && $flag->jurisdiction_id === $tenantId, 404);
        $this->authorize('update', $flag);

        abort_unless($flag->status === VerificationFlag::STATUS_PENDING, 422, 'Only pending flags can be approved.');

        $flag->approveAndApply($request->user());

        return redirect()->back()->with('success', "Approved and updated {$flag->field_name} for {$flag->subject_label}.");
    }

    public function dismiss(Request $request, VerificationFlag $flag): RedirectResponse
    {
        $team = $request->user()->currentTeam;
        $tenantId = $team?->jurisdiction_id;
        abort_unless($tenantId && $flag->jurisdiction_id === $tenantId, 404);
        $this->authorize('update', $flag);

        abort_unless($flag->status === VerificationFlag::STATUS_PENDING, 422, 'Only pending flags can be dismissed.');

        $flag->dismiss($request->user());

        return redirect()->back()->with('success', "Dismissed flag for {$flag->subject_label}.");
    }
}
