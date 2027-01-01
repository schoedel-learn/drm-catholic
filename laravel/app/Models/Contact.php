<?php

namespace App\Models;

use App\Observers\TenantObserver;
use App\Scopes\TenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Str;

class Contact extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'first_name',
        'last_name',
        'title',
        'role',
        'entity_type_id',
        'owner_jurisdiction_id',
        'jurisdiction_id',
        'organization_id',
        'email',
        'secondary_email',
        'phone',
        'secondary_phone',
        'notes',
        'custom_data',
    ];

    protected $casts = [
        'custom_data' => 'array',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope);
        static::observe(TenantObserver::class);

        static::creating(function (self $model): void {
            if (! $model->getKey()) {
                $model->setAttribute($model->getKeyName(), (string) Str::uuid());
            }
        });
    }

    public function jurisdiction(): BelongsTo
    {
        return $this->belongsTo(Jurisdiction::class);
    }

    public function ownerJurisdiction(): BelongsTo
    {
        return $this->belongsTo(Jurisdiction::class, 'owner_jurisdiction_id');
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function entityType(): BelongsTo
    {
        return $this->belongsTo(EntityType::class);
    }

    /**
     * One-to-one relationship with Clergy (if this contact is clergy)
     */
    public function clergy(): HasOne
    {
        return $this->hasOne(Clergy::class);
    }

    /**
     * All positions held by this contact (clergy, religious, or lay; supports dual-org and stacked roles)
     */
    public function positions(): HasMany
    {
        return $this->hasMany(ContactPosition::class);
    }

    /**
     * Currently active positions held by this contact
     */
    public function activePositions(): HasMany
    {
        return $this->positions()->active();
    }

    /**
     * Activity timeline entries (notes, calls, emails, meetings, visits, tasks)
     */
    public function activities(): MorphMany
    {
        return $this->morphMany(Activity::class, 'subject');
    }

    /**
     * Groups, councils, committees, boards, ministry lists, and formation cohorts
     */
    public function groupMemberships(): MorphMany
    {
        return $this->morphMany(GroupMembership::class, 'member');
    }

    /**
     * Diocesan course, workshop, and continuing education enrollments
     */
    public function formationEnrollments(): HasMany
    {
        return $this->hasMany(FormationEnrollment::class);
    }

    /**
     * Issued diocesan certifications and credentials
     */
    public function certifications(): HasMany
    {
        return $this->hasMany(ContactCertification::class);
    }

    /**
     * Diocesan calendar event invitations and attendance records
     */
    public function eventAttendances(): HasMany
    {
        return $this->hasMany(CalendarEventAttendee::class, 'contact_id');
    }

    /**
     * Check if this contact is clergy
     */
    public function isClergy(): bool
    {
        return $this->clergy()->exists();
    }

    /**
     * Get full name
     */
    public function getFullNameAttribute(): string
    {
        return trim("{$this->first_name} {$this->last_name}");
    }

    /**
     * Get display name with title if clergy
     */
    public function getDisplayNameAttribute(): string
    {
        if ($this->isClergy()) {
            return $this->clergy->formal_name;
        }

        return $this->full_name;
    }

    /**
     * Scope for contacts of a specific entity type
     */
    public function scopeOfType($query, $entityTypeSlug)
    {
        return $query->whereHas('entityType', fn ($q) => $q->where('slug', $entityTypeSlug));
    }

    /**
     * Scope for clergy contacts
     */
    public function scopeClergy($query)
    {
        return $query->has('clergy');
    }
}
