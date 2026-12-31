<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class RoleDefinition extends Model
{
    use HasUuids;

    protected $fillable = [
        'jurisdiction_id',
        'slug',
        'common_name',
        'canonical_name',
        'canon_reference',
        'tier',
        'importance_rank',
        'category',
        'scope',
        'parent_office',
        'typical_affiliated_org',
        'description',
        'aliases',
        'is_system',
        'is_active',
    ];

    protected $casts = [
        'tier' => 'integer',
        'importance_rank' => 'integer',
        'aliases' => 'array',
        'is_system' => 'boolean',
        'is_active' => 'boolean',
    ];

    /**
     * Role scopes
     */
    public const SCOPE_DIOCESAN = 'diocesan';

    public const SCOPE_DUAL_ORG = 'dual_org';

    /**
     * Role categories
     */
    public const CATEGORY_GOVERNANCE = 'governance';

    public const CATEGORY_CLERGY_TRIBUNAL = 'clergy_tribunal';

    public const CATEGORY_CONSULTATIVE = 'consultative';

    public const CATEGORY_ADMINISTRATION = 'administration';

    public const CATEGORY_PASTORAL = 'pastoral';

    public const CATEGORY_DUAL_ORG = 'dual_org';

    public const CATEGORY_NATIONAL_USCCB = 'national_usccb';

    public const CATEGORY_PARISH = 'parish';

    public const CATEGORY_SCHOOL = 'school';

    public const CATEGORY_RELIGIOUS_ORDER = 'religious_order';

    public const CATEGORY_SEMINARY = 'seminary';

    public const CATEGORY_CATHOLIC_CHARITIES = 'catholic_charities';

    public const CATEGORY_SACRED_SITE = 'sacred_site';

    public const CATEGORY_UNIVERSITY = 'university';

    public const CATEGORY_HEALTHCARE = 'healthcare';

    public const CATEGORY_UNIVERSAL_HOLY_SEE = 'universal_holy_see';

    protected static function booted(): void
    {
        static::creating(function (self $role): void {
            if (empty($role->slug)) {
                $role->slug = Str::slug($role->common_name, '_');
            }
        });
    }

    public function jurisdiction(): BelongsTo
    {
        return $this->belongsTo(Jurisdiction::class);
    }

    public function positions(): HasMany
    {
        return $this->hasMany(ContactPosition::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeSystem(Builder $query): Builder
    {
        return $query->whereNull('jurisdiction_id')->where('is_system', true);
    }

    public function scopeDiocesan(Builder $query): Builder
    {
        return $query->where('scope', self::SCOPE_DIOCESAN);
    }

    public function scopeDualOrg(Builder $query): Builder
    {
        return $query->where('scope', self::SCOPE_DUAL_ORG);
    }

    /**
     * Return global system roles plus any custom roles belonging to the given jurisdiction.
     */
    public function scopeForJurisdiction(Builder $query, ?string $jurisdictionId): Builder
    {
        return $query->where(function (Builder $q) use ($jurisdictionId) {
            $q->whereNull('jurisdiction_id');

            if ($jurisdictionId) {
                $q->orWhere('jurisdiction_id', $jurisdictionId);
            }
        });
    }

    /**
     * Order diocesan roles by importance rank, then dual-org roles alphabetically.
     */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query
            ->orderByRaw('CASE WHEN importance_rank IS NULL THEN 1 ELSE 0 END')
            ->orderBy('importance_rank')
            ->orderBy('common_name');
    }

    public function isDualOrg(): bool
    {
        return $this->scope === self::SCOPE_DUAL_ORG;
    }
}
