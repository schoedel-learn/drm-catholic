<?php

namespace App\Models;

use App\Services\FormSubmissionProcessor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class VerificationFlag extends Model
{
    use HasUuids;

    protected $fillable = [
        'jurisdiction_id',
        'subject_type',
        'subject_id',
        'subject_label',
        'field_name',
        'current_value',
        'suggested_value',
        'source_url',
        'evidence_snippet',
        'confidence',
        'content_hash',
        'status',
        'reviewed_by',
        'reviewed_at',
    ];

    protected $casts = [
        'confidence' => 'integer',
        'reviewed_at' => 'datetime',
    ];

    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_DISMISSED = 'dismissed';

    public const SUBJECT_JURISDICTION = 'jurisdiction';

    public const SUBJECT_ORGANIZATION = 'organization';

    public const SUBJECT_CONTACT = 'contact';

    public const SUBJECT_FORM_SUBMISSION = 'form_submission';

    /**
     * Fields that may be automatically applied on human approval.
     */
    public const ALLOWED_FIELDS = [
        self::SUBJECT_JURISDICTION => ['bishop', 'email', 'secondary_email', 'phone', 'secondary_phone', 'website', 'address'],
        self::SUBJECT_ORGANIZATION => ['name', 'email', 'secondary_email', 'phone', 'secondary_phone', 'website', 'address'],
        self::SUBJECT_CONTACT => ['first_name', 'last_name', 'title', 'role', 'email', 'secondary_email', 'phone', 'secondary_phone', 'organization_id'],
    ];

    public function jurisdiction(): BelongsTo
    {
        return $this->belongsTo(Jurisdiction::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    public function scopeApproved(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_APPROVED);
    }

    public function scopeDismissed(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_DISMISSED);
    }

    /**
     * Apply the suggested value to the target record and mark this flag approved.
     */
    public function approveAndApply(User $reviewer): void
    {
        DB::transaction(function () use ($reviewer) {
            if ($this->subject_type === self::SUBJECT_FORM_SUBMISSION) {
                $submission = FormSubmission::query()->find($this->subject_id);
                if ($submission) {
                    app(FormSubmissionProcessor::class)->applySubmission($submission);
                    $submission->update(['review_status' => FormSubmission::REVIEW_APPROVED]);
                }
            } elseif (
                in_array($this->subject_type, [self::SUBJECT_ORGANIZATION, self::SUBJECT_CONTACT], true)
                && str_starts_with($this->field_name, 'custom:')
            ) {
                $customKey = substr($this->field_name, 7);
                $target = $this->subject_type === self::SUBJECT_ORGANIZATION
                    ? Organization::withoutGlobalScopes()->find($this->subject_id)
                    : Contact::withoutGlobalScopes()->find($this->subject_id);

                if ($target && $customKey !== '') {
                    $value = $this->suggested_value;
                    if (is_string($value)) {
                        $trimmed = trim($value);
                        if ($trimmed === 'true') {
                            $value = true;
                        } elseif ($trimmed === 'false') {
                            $value = false;
                        } elseif (str_starts_with($trimmed, '[') || str_starts_with($trimmed, '{')) {
                            $decoded = json_decode($trimmed, true);
                            if (json_last_error() === JSON_ERROR_NONE) {
                                $value = $decoded;
                            }
                        }
                    }

                    $customData = $target->custom_data ?? [];
                    $customData[$customKey] = $value;
                    $target->custom_data = $customData;
                    $target->save();
                }

                $this->syncLinkedFormSubmissions(FormSubmission::REVIEW_APPROVED);
            } elseif ($this->subject_type === self::SUBJECT_CONTACT && $this->field_name === 'role_definition_id') {
                $contact = Contact::withoutGlobalScopes()->find($this->subject_id);
                $rawRoleValue = $this->suggested_value;
                $roleIds = [];

                if (is_string($rawRoleValue)) {
                    $trimmed = trim($rawRoleValue);
                    if (str_starts_with($trimmed, '[')) {
                        $decoded = json_decode($trimmed, true);
                        if (is_array($decoded)) {
                            $roleIds = array_values(array_filter($decoded, fn ($id) => is_string($id) && Str::isUuid($id)));
                        }
                    } elseif (Str::isUuid($trimmed)) {
                        $roleIds = [$trimmed];
                    }
                }

                $roles = ($contact && ! empty($roleIds))
                    ? RoleDefinition::query()
                        ->forJurisdiction($contact->owner_jurisdiction_id)
                        ->active()
                        ->whereIn('id', $roleIds)
                        ->get()
                    : collect();

                if ($contact && $roles->isNotEmpty()) {
                    $contact->update([
                        'role' => Str::limit($roles->pluck('common_name')->unique()->implode(', '), 255, ''),
                    ]);

                    foreach ($roles as $role) {
                        ContactPosition::firstOrCreate(
                            [
                                'contact_id' => $contact->id,
                                'organization_id' => $contact->organization_id,
                                'role_definition_id' => $role->id,
                                'status' => ContactPosition::STATUS_ACTIVE,
                                'end_date' => null,
                            ],
                            [
                                'is_primary' => ! $contact->activePositions()->exists(),
                            ],
                        );
                    }
                }

                $this->syncLinkedFormSubmissions(FormSubmission::REVIEW_APPROVED);
            } else {
                $allowed = self::ALLOWED_FIELDS[$this->subject_type] ?? [];

                if (in_array($this->field_name, $allowed, true)) {
                    $target = match ($this->subject_type) {
                        self::SUBJECT_JURISDICTION => Jurisdiction::query()->find($this->subject_id),
                        self::SUBJECT_ORGANIZATION => Organization::withoutGlobalScopes()->find($this->subject_id),
                        self::SUBJECT_CONTACT => Contact::withoutGlobalScopes()->find($this->subject_id),
                        default => null,
                    };

                    if ($target) {
                        $value = $this->suggested_value;

                        if ($this->field_name === 'address' && is_string($value)) {
                            $decoded = json_decode($value, true);
                            $value = is_array($decoded) ? $decoded : $target->address;
                        }

                        if ($this->subject_type === self::SUBJECT_CONTACT && $this->field_name === 'organization_id') {
                            $orgExists = Organization::withoutGlobalScopes()
                                ->where('id', $value)
                                ->where('jurisdiction_id', $target->owner_jurisdiction_id)
                                ->exists();

                            if (! $orgExists) {
                                $value = $target->organization_id;
                            }
                        }

                        $target->update([$this->field_name => $value]);
                    }
                }

                $this->syncLinkedFormSubmissions(FormSubmission::REVIEW_APPROVED);
            }

            $this->update([
                'status' => self::STATUS_APPROVED,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
            ]);
        });
    }

    public function dismiss(User $reviewer): void
    {
        DB::transaction(function () use ($reviewer) {
            if ($this->subject_type === self::SUBJECT_FORM_SUBMISSION) {
                $submission = FormSubmission::query()->find($this->subject_id);
                if ($submission) {
                    $submission->update(['review_status' => FormSubmission::REVIEW_DISMISSED]);
                }
            }

            $this->update([
                'status' => self::STATUS_DISMISSED,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
            ]);

            if ($this->subject_type !== self::SUBJECT_FORM_SUBMISSION) {
                $this->syncLinkedFormSubmissions(FormSubmission::REVIEW_DISMISSED);
            }
        });
    }

    /**
     * When all pending flags for an existing entity from a form submission have been reviewed,
     * update the linked FormSubmission review_status.
     */
    private function syncLinkedFormSubmissions(string $fallbackStatus): void
    {
        if (! in_array($this->subject_type, [self::SUBJECT_CONTACT, self::SUBJECT_ORGANIZATION], true)) {
            return;
        }

        $stillPending = self::query()
            ->where('subject_type', $this->subject_type)
            ->where('subject_id', $this->subject_id)
            ->where('id', '!=', $this->id)
            ->where('status', self::STATUS_PENDING)
            ->exists();

        if ($stillPending) {
            return;
        }

        $pendingSubmissions = FormSubmission::query()
            ->where('entity_id', $this->subject_id)
            ->where('review_status', FormSubmission::REVIEW_PENDING)
            ->get();

        if ($pendingSubmissions->isEmpty()) {
            return;
        }

        $hasAnyApproved = $fallbackStatus === FormSubmission::REVIEW_APPROVED || self::query()
            ->where('subject_type', $this->subject_type)
            ->where('subject_id', $this->subject_id)
            ->where('status', self::STATUS_APPROVED)
            ->exists();

        $nextStatus = $hasAnyApproved ? FormSubmission::REVIEW_APPROVED : FormSubmission::REVIEW_DISMISSED;

        foreach ($pendingSubmissions as $submission) {
            $submission->update(['review_status' => $nextStatus]);
        }
    }
}
