<?php

namespace App\Services;

use App\Models\Contact;
use App\Models\ContactPosition;
use App\Models\CustomField;
use App\Models\Form;
use App\Models\FormSubmission;
use App\Models\Organization;
use App\Models\RoleDefinition;
use App\Models\VerificationFlag;
use App\Scopes\TenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class FormSubmissionProcessor
{
    /**
     * Route a form submission either to the verification queue or straight into the live directory.
     */
    public function process(FormSubmission $submission): void
    {
        $form = $submission->form()->withoutGlobalScopes()->firstOrFail();

        if ($form->requires_review) {
            $this->queueForReview($submission, $form);

            return;
        }

        $this->applySubmission($submission, $form);
    }

    /**
     * Apply a submission directly to the target Contact or Organization record.
     */
    public function applySubmission(FormSubmission $submission, ?Form $form = null): void
    {
        $form ??= $submission->form()->withoutGlobalScopes()->firstOrFail();

        DB::transaction(function () use ($submission, $form) {
            $entity = match ($form->entity_type) {
                'contact' => $this->processContact($submission, $form),
                'organization' => $this->processOrganization($submission, $form),
                default => null,
            };

            if ($entity) {
                $submission->update([
                    'entity_id' => $entity->id,
                    'review_status' => $submission->review_status === FormSubmission::REVIEW_APPROVED
                        ? FormSubmission::REVIEW_APPROVED
                        : FormSubmission::REVIEW_APPLIED,
                ]);
            }
        });
    }

    /**
     * Queue a submission into VerificationFlags instead of mutating live records directly.
     */
    protected function queueForReview(FormSubmission $submission, Form $form): void
    {
        $data = $submission->data ?? [];
        $existing = $this->findExistingEntity($form, $submission->submitter_email);
        $evidence = "Public Form: {$form->name} — Submitted by {$submission->submitter_name} ({$submission->submitter_email})";

        if (! $existing) {
            $labelName = $form->entity_type === 'organization' && filled($data['name'] ?? null)
                ? $data['name']
                : $submission->submitter_name;

            $summaryLines = $this->buildNewRecordSummary($form, $submission);

            VerificationFlag::create([
                'jurisdiction_id' => $form->jurisdiction_id,
                'subject_type' => VerificationFlag::SUBJECT_FORM_SUBMISSION,
                'subject_id' => $submission->id,
                'subject_label' => 'New '.($form->entity_type === 'contact' ? 'Contact' : 'Organization').': '.$labelName,
                'field_name' => 'new_record',
                'current_value' => 'Not in directory',
                'suggested_value' => implode("\n", $summaryLines),
                'evidence_snippet' => $evidence,
                'confidence' => 100,
                'status' => VerificationFlag::STATUS_PENDING,
            ]);

            $submission->update(['review_status' => FormSubmission::REVIEW_PENDING]);

            return;
        }

        $createdFlags = 0;
        $subjectLabel = $form->entity_type === 'contact'
            ? trim("{$existing->first_name} {$existing->last_name}")
            : $existing->name;

        $coreFields = $form->entity_type === 'contact'
            ? ['first_name', 'last_name', 'phone', 'organization_id']
            : ['name', 'phone', 'website', 'address'];

        foreach ($coreFields as $field) {
            if (! array_key_exists($field, $data)) {
                continue;
            }
            $incoming = $data[$field];
            if (! filled($incoming)) {
                continue;
            }

            if ($form->entity_type === 'contact' && $field === 'organization_id') {
                $validOrg = Organization::withoutGlobalScopes()
                    ->where('id', $incoming)
                    ->where('jurisdiction_id', $form->jurisdiction_id)
                    ->exists();
                if (! $validOrg) {
                    continue;
                }
            }

            $current = $existing->{$field};
            $suggestedStr = $this->stringifyValue($incoming);
            $currentStr = $this->stringifyValue($current);

            if ($currentStr === $suggestedStr) {
                continue;
            }

            if ($this->createPendingFlag($form->jurisdiction_id, $form->entity_type, $existing->id, $subjectLabel, $field, $currentStr, $suggestedStr, $evidence)) {
                $createdFlags++;
            }
        }

        if ($form->entity_type === 'contact' && filled($data['role_definition_id'] ?? null)) {
            $roleIds = $this->extractRoleIds($data['role_definition_id']);
            $roleDefs = empty($roleIds)
                ? collect()
                : RoleDefinition::query()
                    ->forJurisdiction($form->jurisdiction_id)
                    ->active()
                    ->whereIn('id', $roleIds)
                    ->get();

            if ($roleDefs->isNotEmpty()) {
                $activePositionRoleIds = $existing->activePositions()
                    ->pluck('role_definition_id')
                    ->filter()
                    ->all();

                $missingRoleIds = $roleDefs->pluck('id')->diff($activePositionRoleIds)->values();

                if ($missingRoleIds->isNotEmpty()) {
                    $currentRoles = $existing->activePositions()->with('roleDefinition')->get()
                        ->pluck('roleDefinition.common_name')
                        ->filter()
                        ->unique()
                        ->implode(', ');
                    $currentRole = $currentRoles !== '' ? $currentRoles : $existing->role;

                    $suggestedRoleValue = $roleDefs->count() === 1
                        ? $roleDefs->first()->id
                        : json_encode($roleDefs->pluck('id')->values()->all());

                    if ($this->createPendingFlag($form->jurisdiction_id, $form->entity_type, $existing->id, $subjectLabel, 'role_definition_id', $currentRole, $suggestedRoleValue, $evidence)) {
                        $createdFlags++;
                    }
                }
            }
        }

        $ignoredKeys = ['first_name', 'last_name', 'name', 'phone', 'website', 'address', 'email', 'organization_id', 'role_definition_id'];
        $existingCustom = $existing->custom_data ?? [];

        foreach ($data as $key => $value) {
            if (in_array($key, $ignoredKeys, true)) {
                continue;
            }
            if ($value === null || $value === '') {
                continue;
            }

            $currentValue = $existingCustom[$key] ?? null;
            $suggestedStr = $this->stringifyValue($value);
            $currentStr = $this->stringifyValue($currentValue);

            if ($currentStr === $suggestedStr) {
                continue;
            }

            if ($this->createPendingFlag($form->jurisdiction_id, $form->entity_type, $existing->id, $subjectLabel, "custom:{$key}", $currentStr, $suggestedStr, $evidence)) {
                $createdFlags++;
            }
        }

        $submission->update([
            'entity_id' => $existing->id,
            'review_status' => $createdFlags > 0 ? FormSubmission::REVIEW_PENDING : FormSubmission::REVIEW_APPLIED,
        ]);
    }

    protected function processContact(FormSubmission $submission, Form $form): Model
    {
        $data = $submission->data ?? [];
        $email = $submission->submitter_email;
        $name = $submission->submitter_name;

        $contact = Contact::withoutGlobalScope(TenantScope::class)
            ->where('owner_jurisdiction_id', $form->jurisdiction_id)
            ->where('email', $email)
            ->first();

        if (! $contact) {
            $parts = explode(' ', $name, 2);
            $firstName = $parts[0];
            $lastName = $parts[1] ?? '';

            $contact = new Contact;
            $contact->id = (string) Str::uuid();
            $contact->jurisdiction_id = $form->jurisdiction_id;
            $contact->owner_jurisdiction_id = $form->jurisdiction_id;
            $contact->first_name = $firstName;
            $contact->last_name = $lastName;
            $contact->role = 'Unassigned';
            $contact->email = $email;
        }

        if (filled($data['first_name'] ?? null)) {
            $contact->first_name = $data['first_name'];
        }
        if (filled($data['last_name'] ?? null)) {
            $contact->last_name = $data['last_name'];
        }
        if (filled($data['phone'] ?? null)) {
            $contact->phone = $data['phone'];
        }

        if (filled($data['organization_id'] ?? null)) {
            $orgExists = Organization::withoutGlobalScopes()
                ->where('id', $data['organization_id'])
                ->where('jurisdiction_id', $form->jurisdiction_id)
                ->exists();

            if ($orgExists) {
                $contact->organization_id = $data['organization_id'];
            }
        }

        $roleDefs = collect();
        if (filled($data['role_definition_id'] ?? null)) {
            $roleIds = $this->extractRoleIds($data['role_definition_id']);
            if (! empty($roleIds)) {
                $roleDefs = RoleDefinition::query()
                    ->forJurisdiction($form->jurisdiction_id)
                    ->active()
                    ->whereIn('id', $roleIds)
                    ->get();

                if ($roleDefs->isNotEmpty()) {
                    $contact->role = Str::limit($roleDefs->pluck('common_name')->unique()->implode(', '), 255, '');
                }
            }
        }

        $customData = $contact->custom_data ?? [];
        foreach ($data as $key => $value) {
            if (in_array($key, ['first_name', 'last_name', 'phone', 'email', 'organization_id', 'role_definition_id'], true)) {
                continue;
            }
            if ($value === null || $value === '') {
                continue;
            }
            $customData[$key] = $value;
        }
        $contact->custom_data = $customData;

        $contact->save();

        foreach ($roleDefs as $roleDef) {
            ContactPosition::firstOrCreate(
                [
                    'contact_id' => $contact->id,
                    'organization_id' => $contact->organization_id,
                    'role_definition_id' => $roleDef->id,
                    'status' => ContactPosition::STATUS_ACTIVE,
                    'end_date' => null,
                ],
                [
                    'is_primary' => ! $contact->activePositions()->exists(),
                ],
            );
        }

        return $contact;
    }

    protected function processOrganization(FormSubmission $submission, Form $form): Model
    {
        $data = $submission->data ?? [];
        $email = $submission->submitter_email;

        $org = Organization::withoutGlobalScope(TenantScope::class)
            ->where('jurisdiction_id', $form->jurisdiction_id)
            ->where('email', $email)
            ->first();

        if (! $org) {
            $org = new Organization;
            $org->id = (string) Str::uuid();
            $org->jurisdiction_id = $form->jurisdiction_id;
            $org->name = $submission->submitter_name;
            $org->email = $email;
        }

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

        $customData = $org->custom_data ?? [];
        foreach ($data as $key => $value) {
            if (in_array($key, ['name', 'phone', 'website', 'address', 'email'], true)) {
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

    private function findExistingEntity(Form $form, ?string $email): ?Model
    {
        if (! $email) {
            return null;
        }

        return match ($form->entity_type) {
            'contact' => Contact::withoutGlobalScope(TenantScope::class)
                ->where('owner_jurisdiction_id', $form->jurisdiction_id)
                ->where('email', $email)
                ->first(),
            'organization' => Organization::withoutGlobalScope(TenantScope::class)
                ->where('jurisdiction_id', $form->jurisdiction_id)
                ->where('email', $email)
                ->first(),
            default => null,
        };
    }

    private function createPendingFlag(
        string $jurisdictionId,
        string $subjectType,
        string $subjectId,
        string $subjectLabel,
        string $fieldName,
        ?string $currentValue,
        ?string $suggestedValue,
        string $evidence,
    ): bool {
        $duplicate = VerificationFlag::query()
            ->where('jurisdiction_id', $jurisdictionId)
            ->where('subject_type', $subjectType)
            ->where('subject_id', $subjectId)
            ->where('field_name', $fieldName)
            ->where('suggested_value', $suggestedValue)
            ->where('status', VerificationFlag::STATUS_PENDING)
            ->exists();

        if ($duplicate) {
            return false;
        }

        VerificationFlag::create([
            'jurisdiction_id' => $jurisdictionId,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'subject_label' => $subjectLabel,
            'field_name' => $fieldName,
            'current_value' => $currentValue,
            'suggested_value' => $suggestedValue,
            'evidence_snippet' => $evidence,
            'confidence' => 100,
            'status' => VerificationFlag::STATUS_PENDING,
        ]);

        return true;
    }

    /**
     * @return array<int, string>
     */
    private function buildNewRecordSummary(Form $form, FormSubmission $submission): array
    {
        $data = $submission->data ?? [];
        $lines = ["Email: {$submission->submitter_email}"];

        $customLabels = CustomField::withoutGlobalScopes()
            ->where('jurisdiction_id', $form->jurisdiction_id)
            ->where('entity_type', $form->entity_type)
            ->pluck('label', 'key');

        $standardLabels = [
            'first_name' => 'First Name',
            'last_name' => 'Last Name',
            'name' => 'Organization Name',
            'phone' => 'Phone Number',
            'website' => 'Website URL',
            'organization_id' => 'Parish / Organization',
            'role_definition_id' => 'Canonical Role / Position',
        ];

        foreach ($data as $key => $value) {
            if ($value === null || $value === '' || $value === []) {
                continue;
            }

            $label = $customLabels[$key] ?? $standardLabels[$key] ?? Str::headline($key);
            $displayValue = $this->formatSummaryValue($key, $value, $form->jurisdiction_id);
            $lines[] = "{$label}: {$displayValue}";
        }

        return $lines;
    }

    private function formatSummaryValue(string $key, mixed $value, string $jurisdictionId): string
    {
        if ($key === 'organization_id' && is_string($value)) {
            return Organization::withoutGlobalScopes()
                ->where('jurisdiction_id', $jurisdictionId)
                ->where('id', $value)
                ->value('name') ?? $value;
        }

        if ($key === 'role_definition_id') {
            $roleIds = $this->extractRoleIds($value);
            if (! empty($roleIds)) {
                $names = RoleDefinition::query()
                    ->forJurisdiction($jurisdictionId)
                    ->whereIn('id', $roleIds)
                    ->pluck('common_name')
                    ->unique()
                    ->values()
                    ->all();

                return ! empty($names) ? implode(', ', $names) : (is_array($value) ? implode(', ', $value) : (string) $value);
            }
        }

        if (is_array($value)) {
            return implode(', ', $value);
        }

        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }

        return (string) $value;
    }

    /**
     * @return array<int, string>
     */
    private function extractRoleIds(mixed $raw): array
    {
        if (is_array($raw)) {
            return array_values(array_unique(array_filter($raw, fn ($id) => is_string($id) && Str::isUuid($id))));
        }

        if (is_string($raw) && Str::isUuid($raw)) {
            return [$raw];
        }

        return [];
    }

    private function stringifyValue(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if (is_array($value)) {
            return json_encode($value);
        }

        return (string) $value;
    }
}
