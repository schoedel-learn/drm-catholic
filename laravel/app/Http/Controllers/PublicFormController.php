<?php

namespace App\Http\Controllers;

use App\Models\CustomField;
use App\Models\Form;
use App\Models\FormSubmission;
use App\Models\Organization;
use App\Models\RoleDefinition;
use App\Services\FormSubmissionProcessor;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class PublicFormController extends Controller
{
    public function show(string $token)
    {
        $form = Form::withoutGlobalScopes()->where('token', $token)->firstOrFail();

        if (! $form->isAccessible()) {
            return Inertia::render('PublicForm/Expired', [
                'message' => $form->isExpired() ? 'This form has expired.' : 'This form is no longer accepting responses.',
            ]);
        }

        $customFields = CustomField::withoutGlobalScopes()
            ->where('jurisdiction_id', $form->jurisdiction_id)
            ->where('entity_type', $form->entity_type)
            ->whereIn('key', $form->fields)
            ->orderBy('order')
            ->get()
            ->keyBy('key');

        $standardFieldDefinitions = [
            'first_name' => ['key' => 'first_name', 'label' => 'First Name', 'type' => 'text', 'required' => false, 'options' => null],
            'last_name' => ['key' => 'last_name', 'label' => 'Last Name', 'type' => 'text', 'required' => false, 'options' => null],
            'name' => ['key' => 'name', 'label' => 'Organization Name', 'type' => 'text', 'required' => false, 'options' => null],
            'phone' => ['key' => 'phone', 'label' => 'Phone Number', 'type' => 'phone', 'required' => false, 'options' => null],
            'website' => ['key' => 'website', 'label' => 'Website URL', 'type' => 'url', 'required' => false, 'options' => null],
        ];

        if (in_array('organization_id', $form->fields, true)) {
            $standardFieldDefinitions['organization_id'] = [
                'key' => 'organization_id',
                'label' => 'Parish / Organization',
                'type' => 'entity_select',
                'required' => false,
                'options' => Organization::withoutGlobalScopes()
                    ->where('jurisdiction_id', $form->jurisdiction_id)
                    ->orderBy('name')
                    ->get(['id', 'name'])
                    ->map(fn (Organization $org) => [
                        'value' => $org->id,
                        'label' => $org->name,
                    ])
                    ->values()
                    ->all(),
            ];
        }

        if (in_array('role_definition_id', $form->fields, true)) {
            $roles = RoleDefinition::query()
                ->forJurisdiction($form->jurisdiction_id)
                ->active()
                ->where('category', '!=', RoleDefinition::CATEGORY_UNIVERSAL_HOLY_SEE)
                ->ordered()
                ->get(['id', 'common_name', 'category']);

            $categoryLabels = [
                RoleDefinition::CATEGORY_GOVERNANCE => 'Governance',
                RoleDefinition::CATEGORY_CLERGY_TRIBUNAL => 'Clergy & Tribunal',
                RoleDefinition::CATEGORY_CONSULTATIVE => 'Consultative Bodies',
                RoleDefinition::CATEGORY_ADMINISTRATION => 'Administration',
                RoleDefinition::CATEGORY_PASTORAL => 'Pastoral & Ministry',
                RoleDefinition::CATEGORY_DUAL_ORG => 'Dual-Organization Leadership',
                RoleDefinition::CATEGORY_NATIONAL_USCCB => 'National (USCCB)',
                RoleDefinition::CATEGORY_PARISH => 'Parish',
                RoleDefinition::CATEGORY_SCHOOL => 'Catholic School',
                RoleDefinition::CATEGORY_RELIGIOUS_ORDER => 'Religious Order',
                RoleDefinition::CATEGORY_SEMINARY => 'Seminary & Formation',
                RoleDefinition::CATEGORY_CATHOLIC_CHARITIES => 'Catholic Charities',
                RoleDefinition::CATEGORY_SACRED_SITE => 'Shrines & Missions',
                RoleDefinition::CATEGORY_UNIVERSITY => 'Catholic University',
                RoleDefinition::CATEGORY_HEALTHCARE => 'Catholic Healthcare',
            ];

            $groups = $roles
                ->groupBy('category')
                ->map(fn ($items, string $category) => [
                    'label' => $categoryLabels[$category] ?? Str::headline($category),
                    'options' => $items->map(fn (RoleDefinition $role) => [
                        'value' => $role->id,
                        'label' => $role->common_name,
                    ])->values()->all(),
                ])
                ->values()
                ->all();

            $standardFieldDefinitions['role_definition_id'] = [
                'key' => 'role_definition_id',
                'label' => 'Canonical Role / Position',
                'type' => 'role_select',
                'required' => false,
                'groups' => $groups,
            ];
        }

        $resolvedFields = collect($form->fields)
            ->map(function (string $key) use ($customFields, $standardFieldDefinitions) {
                if ($customFields->has($key)) {
                    return $customFields->get($key);
                }

                return $standardFieldDefinitions[$key] ?? null;
            })
            ->filter()
            ->values();

        return Inertia::render('PublicForm/Show', [
            'form' => [
                'name' => $form->name,
                'description' => $form->description,
                'entity_type' => $form->entity_type,
                'token' => $form->token,
                'requires_review' => (bool) $form->requires_review,
            ],
            'fields' => $resolvedFields,
        ]);
    }

    public function submit(Request $request, string $token)
    {
        $form = Form::withoutGlobalScopes()->where('token', $token)->firstOrFail();

        if (! $form->isAccessible()) {
            return back()->withErrors(['form' => 'This form is no longer accepting responses.']);
        }

        // Rate limiting: 10 submissions per hour per IP
        $key = 'form-submit:'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 10)) {
            return back()->withErrors(['form' => 'Too many submissions. Please try again later.']);
        }
        RateLimiter::hit($key, 3600);

        // Honeypot check (bot protection)
        if ($request->filled('website_url')) {
            return Inertia::render('PublicForm/ThankYou', [
                'formName' => $form->name,
                'requiresReview' => (bool) $form->requires_review,
            ]);
        }

        $customFields = CustomField::withoutGlobalScopes()
            ->where('jurisdiction_id', $form->jurisdiction_id)
            ->where('entity_type', $form->entity_type)
            ->whereIn('key', $form->fields)
            ->get();

        $rules = [
            'submitter_email' => 'required|email',
            'submitter_name' => 'required|string|max:255',
            'data' => 'nullable|array',
        ];

        if (in_array('organization_id', $form->fields, true)) {
            $rules['data.organization_id'] = [
                'nullable',
                'uuid',
                Rule::exists('organizations', 'id')->where('jurisdiction_id', $form->jurisdiction_id),
            ];
        }

        if (in_array('role_definition_id', $form->fields, true)) {
            $rules['data.role_definition_id'] = [
                'nullable',
                'uuid',
                Rule::exists('role_definitions', 'id')->where(function ($query) use ($form) {
                    $query->where('is_active', true)
                        ->where(function ($q) use ($form) {
                            $q->whereNull('jurisdiction_id')
                                ->orWhere('jurisdiction_id', $form->jurisdiction_id);
                        });
                }),
            ];
        }

        foreach ($customFields as $field) {
            if ($field->required) {
                $rules["data.{$field->key}"] = $field->type === 'checkbox' ? 'accepted' : 'required';
            }
        }

        $validated = $request->validate($rules);
        $submittedData = Arr::only($request->input('data', []), $form->fields);

        $submission = FormSubmission::create([
            'form_id' => $form->id,
            'submitter_email' => $validated['submitter_email'],
            'submitter_name' => $validated['submitter_name'],
            'data' => $submittedData,
            'submitted_at' => now(),
            'ip_address' => $request->ip(),
            'review_status' => $form->requires_review
                ? FormSubmission::REVIEW_PENDING
                : FormSubmission::REVIEW_APPLIED,
        ]);

        app(FormSubmissionProcessor::class)->process($submission);

        return Inertia::render('PublicForm/ThankYou', [
            'formName' => $form->name,
            'requiresReview' => (bool) $form->requires_review,
        ]);
    }
}
