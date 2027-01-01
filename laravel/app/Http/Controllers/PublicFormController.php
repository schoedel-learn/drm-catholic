<?php

namespace App\Http\Controllers;

use App\Models\CustomField;
use App\Models\Form;
use App\Models\FormSubmission;
use App\Services\FormSubmissionProcessor;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\RateLimiter;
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

        // Get the custom fields for this form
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
            // Silently reject bot submissions
            return Inertia::render('PublicForm/ThankYou', [
                'formName' => $form->name,
            ]);
        }

        // Validate required fields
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

        foreach ($customFields as $field) {
            if ($field->required) {
                $rules["data.{$field->key}"] = $field->type === 'checkbox' ? 'accepted' : 'required';
            }
        }

        $validated = $request->validate($rules);
        $submittedData = Arr::only($request->input('data', []), $form->fields);

        // Create submission
        $submission = FormSubmission::create([
            'form_id' => $form->id,
            'submitter_email' => $validated['submitter_email'],
            'submitter_name' => $validated['submitter_name'],
            'data' => $submittedData,
            'submitted_at' => now(),
            'ip_address' => $request->ip(),
        ]);

        // Process submission to update/create Contact or Organization
        app(FormSubmissionProcessor::class)->process($submission);

        return Inertia::render('PublicForm/ThankYou', [
            'formName' => $form->name,
        ]);
    }
}
