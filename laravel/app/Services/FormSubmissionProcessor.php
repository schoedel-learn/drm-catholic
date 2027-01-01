<?php

namespace App\Services;

use App\Models\Contact;
use App\Models\Form;
use App\Models\FormSubmission;
use App\Models\Organization;
use App\Scopes\TenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class FormSubmissionProcessor
{
    /**
     * Process a form submission to update or create the underlying entity.
     */
    public function process(FormSubmission $submission): void
    {
        $form = $submission->form()->withoutGlobalScopes()->firstOrFail();

        // We must perform matching within the correct jurisdiction context
        // and bypass the TenantScope which relies on auth user (since this is a guest action)

        DB::transaction(function () use ($submission, $form) {
            $entity = match ($form->entity_type) {
                'contact' => $this->processContact($submission, $form),
                'organization' => $this->processOrganization($submission, $form),
                default => null,
            };

            if ($entity) {
                $submission->update(['entity_id' => $entity->id]);
            }
        });
    }

    protected function processContact(FormSubmission $submission, Form $form): Model
    {
        $data = $submission->data ?? [];
        $email = $submission->submitter_email;
        $name = $submission->submitter_name;

        // 1. Find or Create Contact
        // Bypassing Global Scope to search by jurisdiction_id manually
        $contact = Contact::withoutGlobalScope(TenantScope::class)
            ->where('owner_jurisdiction_id', $form->jurisdiction_id)
            ->where('email', $email)
            ->first();

        if (! $contact) {
            // Split name if possible
            $parts = explode(' ', $name, 2);
            $firstName = $parts[0];
            $lastName = $parts[1] ?? '';

            $contact = new Contact;
            $contact->id = (string) Str::uuid();
            $contact->jurisdiction_id = $form->jurisdiction_id;
            $contact->owner_jurisdiction_id = $form->jurisdiction_id;
            $contact->first_name = $firstName;
            $contact->last_name = $lastName;
            $contact->role = 'Unassigned'; // Required field
            $contact->email = $email;
        }

        // 2. Update Basic Fields if non-blank in form data
        if (filled($data['first_name'] ?? null)) {
            $contact->first_name = $data['first_name'];
        }
        if (filled($data['last_name'] ?? null)) {
            $contact->last_name = $data['last_name'];
        }
        if (filled($data['phone'] ?? null)) {
            $contact->phone = $data['phone'];
        }

        // 3. Merge Custom Fields (skip blank strings/nulls; keep explicit booleans like false)
        $customData = $contact->custom_data ?? [];
        foreach ($data as $key => $value) {
            // Skip core fields we handled above
            if (in_array($key, ['first_name', 'last_name', 'phone', 'email'])) {
                continue;
            }
            if ($value === null || $value === '') {
                continue;
            }
            $customData[$key] = $value;
        }
        $contact->custom_data = $customData;

        $contact->save();

        return $contact;
    }

    protected function processOrganization(FormSubmission $submission, Form $form): Model
    {
        $data = $submission->data ?? [];
        $email = $submission->submitter_email; // Often the contact person's email

        // Search by email is weaker for Org, but if 'website' or 'name' is in data, we could use that.
        // For now, sticking to the requirements: "self-identify method where users provide their email"
        // Ideally Organizations have an email field.

        $org = Organization::withoutGlobalScope(TenantScope::class)
            ->where('jurisdiction_id', $form->jurisdiction_id)
            ->where('email', $email)
            ->first();

        if (! $org) {
            $org = new Organization;
            $org->id = (string) Str::uuid();
            $org->jurisdiction_id = $form->jurisdiction_id;
            $org->name = $submission->submitter_name; // Defaulting org name to submitter name if new
            $org->email = $email;
        }

        // Update Basic Fields if non-blank in form data
        if (filled($data['name'] ?? null)) {
            $org->name = $data['name'];
        }
        if (filled($data['phone'] ?? null)) {
            $org->phone = $data['phone'];
        }
        if (filled($data['website'] ?? null)) {
            $org->website = $data['website'];
        }
        if (filled($data['address'] ?? null)) {
            $org->address = $data['address'];
        }

        // Merge Custom Fields (skip blank strings/nulls; keep explicit booleans like false)
        $customData = $org->custom_data ?? [];
        foreach ($data as $key => $value) {
            if (in_array($key, ['name', 'phone', 'website', 'address', 'email'])) {
                continue;
            }
            if ($value === null || $value === '') {
                continue;
            }
            $customData[$key] = $value;
        }
        $org->custom_data = $customData;

        $org->save();

        return $org;
    }
}
