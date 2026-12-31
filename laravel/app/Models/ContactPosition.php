<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContactPosition extends Model
{
    use HasUuids;

    protected $fillable = [
        'contact_id',
        'organization_id',
        'role_definition_id',
        'local_title',
        'start_date',
        'end_date',
        'is_primary',
        'is_liaison',
        'status',
        'notes',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'is_primary' => 'boolean',
        'is_liaison' => 'boolean',
    ];

    /**
     * Position statuses (matching ClergyAssignment)
     */
    public const STATUS_ACTIVE = 'active';

    public const STATUS_PENDING = 'pending';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_REVOKED = 'revoked';

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function roleDefinition(): BelongsTo
    {
        return $this->belongsTo(RoleDefinition::class);
    }

    /**
     * Display title: diocese-specific local title when set, otherwise canonical common name.
     */
    public function getDisplayTitleAttribute(): ?string
    {
        return $this->local_title ?: $this->roleDefinition?->common_name;
    }

    public function isCurrent(): bool
    {
        return $this->status === self::STATUS_ACTIVE && $this->end_date === null;
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE)->whereNull('end_date');
    }

    public function scopePrimary(Builder $query): Builder
    {
        return $query->where('is_primary', true);
    }

    public function scopeLiaison(Builder $query): Builder
    {
        return $query->where('is_liaison', true);
    }

    public function scopeAtOrganization(Builder $query, string $organizationId): Builder
    {
        return $query->where('organization_id', $organizationId);
    }

    public function scopeForRoleSlug(Builder $query, string $slug): Builder
    {
        return $query->whereHas('roleDefinition', fn (Builder $q) => $q->where('slug', $slug));
    }

    public function end(?string $reason = null): void
    {
        $this->update([
            'end_date' => now(),
            'status' => self::STATUS_COMPLETED,
            'notes' => $reason ? ($this->notes ? "{$this->notes}\n{$reason}" : $reason) : $this->notes,
        ]);
    }
}
