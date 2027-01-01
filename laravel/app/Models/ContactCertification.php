<?php

namespace App\Models;

use App\Observers\TenantObserver;
use App\Scopes\TenantScope;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContactCertification extends Model
{
    use HasUuids;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_REVOKED = 'revoked';

    public const STATUS_PENDING_RENEWAL = 'pending_renewal';

    public const STATUSES = [
        self::STATUS_ACTIVE,
        self::STATUS_EXPIRED,
        self::STATUS_REVOKED,
        self::STATUS_PENDING_RENEWAL,
    ];

    protected $fillable = [
        'jurisdiction_id',
        'contact_id',
        'formation_program_id',
        'formation_enrollment_id',
        'name',
        'category',
        'issuing_body',
        'certificate_number',
        'issued_at',
        'expires_at',
        'credit_hours',
        'status',
        'issued_by',
        'notes',
    ];

    protected $casts = [
        'issued_at' => 'date',
        'expires_at' => 'date',
        'credit_hours' => 'float',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope);
        static::observe(TenantObserver::class);
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(FormationProgram::class, 'formation_program_id');
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(FormationEnrollment::class, 'formation_enrollment_id');
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function effectiveStatus(): string
    {
        if ($this->status === self::STATUS_REVOKED) {
            return self::STATUS_REVOKED;
        }

        if ($this->expires_at !== null) {
            if ($this->expires_at->isPast() && ! $this->expires_at->isToday()) {
                return self::STATUS_EXPIRED;
            }

            if ($this->status === self::STATUS_ACTIVE && $this->expires_at->lte(now()->addDays(60))) {
                return 'expiring_soon';
            }
        }

        return $this->status;
    }
}
