<?php

namespace App\Models;

use App\Observers\TenantObserver;
use App\Scopes\TenantScope;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Organization extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'jurisdiction_id',
        'entity_type_id',
        'leader_id',
        'name',
        'address',
        'phone',
        'secondary_phone',
        'email',
        'secondary_email',
        'website',
        'mass_schedule',
        'custom_data',
        'google_place_id',
        'google_formatted_address',
        'google_maps_url',
        'google_lat',
        'google_lng',
    ];

    protected $casts = [
        'address' => 'array',
        'mass_schedule' => 'array',
        'custom_data' => 'array',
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

    public function entityType(): BelongsTo
    {
        return $this->belongsTo(EntityType::class);
    }

    /**
     * Leader (typically a clergy contact)
     */
    public function leader(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'leader_id');
    }

    /**
     * Contacts directly associated with this organization
     */
    public function contacts(): HasMany
    {
        return $this->hasMany(Contact::class);
    }

    /**
     * All clergy assignments to this organization
     */
    public function clergyAssignments(): HasMany
    {
        return $this->hasMany(ClergyAssignment::class);
    }

    /**
     * Current active clergy assignments
     */
    public function currentClergy(): HasMany
    {
        return $this->clergyAssignments()->active();
    }

    /**
     * All contact positions at this organization (clergy, religious, or lay)
     */
    public function positions(): HasMany
    {
        return $this->hasMany(ContactPosition::class);
    }

    /**
     * Currently active contact positions at this organization
     */
    public function currentPositions(): HasMany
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
     * Groups, deaneries, councils, and committees
     */
    public function groupMemberships(): MorphMany
    {
        return $this->morphMany(GroupMembership::class, 'member');
    }

    /**
     * Get the pastor (primary clergy assignment)
     */
    public function getPastorAttribute(): ?Clergy
    {
        $assignment = $this->currentClergy()
            ->where('is_primary', true)
            ->with('clergy.contact')
            ->first();

        return $assignment?->clergy;
    }

    /**
     * Scope for organizations of a specific entity type
     */
    public function scopeOfType($query, $entityTypeSlug)
    {
        return $query->whereHas('entityType', fn ($q) => $q->where('slug', $entityTypeSlug));
    }

    /**
     * Scope for parishes
     */
    public function scopeParishes($query)
    {
        return $query->ofType(EntityType::SLUG_PARISH);
    }

    /**
     * Scope for schools
     */
    public function scopeSchools($query)
    {
        return $query->ofType(EntityType::SLUG_SCHOOL);
    }
}
