<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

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

    /**
     * Fields that may be automatically applied on human approval.
     */
    public const ALLOWED_FIELDS = [
        self::SUBJECT_JURISDICTION => ['bishop', 'email', 'secondary_email', 'phone', 'secondary_phone', 'website', 'address'],
        self::SUBJECT_ORGANIZATION => ['name', 'email', 'secondary_email', 'phone', 'secondary_phone', 'website', 'address'],
        self::SUBJECT_CONTACT => ['title', 'role', 'email', 'secondary_email', 'phone', 'secondary_phone'],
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

                    $target->update([$this->field_name => $value]);
                }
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
        $this->update([
            'status' => self::STATUS_DISMISSED,
            'reviewed_by' => $reviewer->id,
            'reviewed_at' => now(),
        ]);
    }
}
