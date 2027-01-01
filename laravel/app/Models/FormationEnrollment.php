<?php

namespace App\Models;

use App\Observers\TenantObserver;
use App\Scopes\TenantScope;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class FormationEnrollment extends Model
{
    use HasUuids;

    public const STATUS_REGISTERED = 'registered';

    public const STATUS_ATTENDED = 'attended';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_WITHDRAWN = 'withdrawn';

    public const STATUS_NO_SHOW = 'no_show';

    public const STATUSES = [
        self::STATUS_REGISTERED,
        self::STATUS_ATTENDED,
        self::STATUS_COMPLETED,
        self::STATUS_WITHDRAWN,
        self::STATUS_NO_SHOW,
    ];

    protected $fillable = [
        'jurisdiction_id',
        'formation_program_id',
        'formation_session_id',
        'contact_id',
        'status',
        'enrolled_at',
        'completed_at',
        'hours_earned',
        'notes',
    ];

    protected $casts = [
        'enrolled_at' => 'date',
        'completed_at' => 'date',
        'hours_earned' => 'float',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope);
        static::observe(TenantObserver::class);
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(FormationProgram::class, 'formation_program_id');
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(FormationSession::class, 'formation_session_id');
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function certification(): HasOne
    {
        return $this->hasOne(ContactCertification::class, 'formation_enrollment_id');
    }
}
