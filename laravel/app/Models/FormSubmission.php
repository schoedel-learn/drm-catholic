<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FormSubmission extends Model
{
    use HasUuids;

    public const REVIEW_APPLIED = 'applied';

    public const REVIEW_PENDING = 'pending_review';

    public const REVIEW_APPROVED = 'approved';

    public const REVIEW_DISMISSED = 'dismissed';

    protected $fillable = [
        'form_id',
        'entity_id',
        'submitter_email',
        'submitter_name',
        'data',
        'submitted_at',
        'ip_address',
        'review_status',
    ];

    protected $casts = [
        'data' => 'array',
        'submitted_at' => 'datetime',
    ];

    public function form(): BelongsTo
    {
        return $this->belongsTo(Form::class);
    }
}
