<?php

namespace App\Models;

use App\Observers\TenantObserver;
use App\Scopes\TenantScope;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class FormationProgram extends Model
{
    use HasUuids;

    public const TYPE_CERTIFICATION = 'certification_program';

    public const TYPE_COURSE = 'course';

    public const TYPE_WORKSHOP = 'workshop';

    public const TYPE_RETREAT = 'retreat';

    public const TYPE_CONTINUING_ED = 'continuing_ed';

    public const TYPE_LABELS = [
        self::TYPE_CERTIFICATION => 'Certification Program',
        self::TYPE_COURSE => 'Course',
        self::TYPE_WORKSHOP => 'Workshop',
        self::TYPE_RETREAT => 'Retreat / Day of Reflection',
        self::TYPE_CONTINUING_ED => 'Continuing Education',
    ];

    protected $fillable = [
        'jurisdiction_id',
        'title',
        'code',
        'type',
        'category',
        'description',
        'credit_hours',
        'validity_months',
        'grants_certification_name',
        'default_location',
        'sponsoring_office',
        'is_active',
    ];

    protected $casts = [
        'credit_hours' => 'float',
        'validity_months' => 'integer',
        'is_active' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope);
        static::observe(TenantObserver::class);
    }

    public function jurisdiction(): BelongsTo
    {
        return $this->belongsTo(Jurisdiction::class);
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(FormationSession::class)->orderByDesc('start_at');
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(FormationEnrollment::class);
    }

    public function certifications(): HasMany
    {
        return $this->hasMany(ContactCertification::class);
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPE_LABELS[$this->type] ?? Str::headline($this->type);
    }
}
