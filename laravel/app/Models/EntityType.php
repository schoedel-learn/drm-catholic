<?php

namespace App\Models;

use App\Observers\TenantObserver;
use App\Scopes\TenantScope;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class EntityType extends Model
{
    use HasUuids;

    protected $fillable = [
        'jurisdiction_id',
        'name',
        'slug',
        'base_entity',
        'icon',
        'color',
        'description',
        'default_fields',
        'required_fields',
        'is_system',
        'is_active',
    ];

    protected $casts = [
        'default_fields' => 'array',
        'required_fields' => 'array',
        'is_system' => 'boolean',
        'is_active' => 'boolean',
    ];

    /**
     * Base entity types
     */
    public const BASE_CONTACT = 'contact';

    public const BASE_ORGANIZATION = 'organization';

    public const BASE_STANDALONE = 'standalone';

    /**
     * System entity type slugs
     */
    public const SLUG_CLERGY = 'clergy';

    public const SLUG_PARISH = 'parish';

    public const SLUG_SCHOOL = 'school';

    public const SLUG_OFFICE = 'office';

    public const SLUG_AFFILIATED_AGENCY = 'affiliated_agency';

    public const SLUG_FOUNDATION = 'foundation';

    public const SLUG_COUNCIL = 'council';

    public const SLUG_SEMINARY = 'seminary';

    public const SLUG_HEALTHCARE = 'healthcare';

    public const SLUG_PARISH_CLUSTER = 'parish_cluster';

    public const SLUG_SACRED_SITE = 'sacred_site';

    public const SLUG_SVDP = 'st_vincent_de_paul';

    public const SLUG_APOSTOLATE = 'apostolate';

    public const SLUG_DEPARTMENT = 'department';

    public const SLUG_SECRETARIAT = 'secretariat';

    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope);
        static::observe(TenantObserver::class);

        static::creating(function (EntityType $entityType) {
            if (empty($entityType->slug)) {
                $entityType->slug = Str::slug($entityType->name, '_');
            }
        });
    }

    public function jurisdiction(): BelongsTo
    {
        return $this->belongsTo(Jurisdiction::class);
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(Contact::class);
    }

    public function organizations(): HasMany
    {
        return $this->hasMany(Organization::class);
    }

    /**
     * Check if this type extends Contact
     */
    public function isContactBased(): bool
    {
        return $this->base_entity === self::BASE_CONTACT;
    }

    /**
     * Check if this type extends Organization
     */
    public function isOrganizationBased(): bool
    {
        return $this->base_entity === self::BASE_ORGANIZATION;
    }

    /**
     * Get icon with default fallback
     */
    public function getIconAttribute($value): string
    {
        if ($value) {
            return $value;
        }

        return match ($this->base_entity) {
            self::BASE_CONTACT => 'user',
            self::BASE_ORGANIZATION => 'building',
            default => 'box',
        };
    }

    /**
     * Get color with default fallback
     */
    public function getColorAttribute($value): string
    {
        if ($value) {
            return $value;
        }

        return match ($this->base_entity) {
            self::BASE_CONTACT => 'blue',
            self::BASE_ORGANIZATION => 'green',
            default => 'slate',
        };
    }

    /**
     * Seed default entity types for a jurisdiction
     */
    public static function seedDefaults(Jurisdiction $jurisdiction): void
    {
        $defaults = [
            [
                'name' => 'Clergy',
                'slug' => self::SLUG_CLERGY,
                'base_entity' => self::BASE_CONTACT,
                'icon' => 'church',
                'color' => 'purple',
                'is_system' => true,
            ],
            [
                'name' => 'Parish',
                'slug' => self::SLUG_PARISH,
                'base_entity' => self::BASE_ORGANIZATION,
                'icon' => 'building-2',
                'color' => 'emerald',
                'is_system' => true,
            ],
            [
                'name' => 'School',
                'slug' => self::SLUG_SCHOOL,
                'base_entity' => self::BASE_ORGANIZATION,
                'icon' => 'graduation-cap',
                'color' => 'blue',
                'is_system' => true,
            ],
            [
                'name' => 'Office',
                'slug' => self::SLUG_OFFICE,
                'base_entity' => self::BASE_ORGANIZATION,
                'icon' => 'briefcase',
                'color' => 'slate',
                'is_system' => true,
            ],
            [
                'name' => 'Affiliated Agency',
                'slug' => self::SLUG_AFFILIATED_AGENCY,
                'base_entity' => self::BASE_ORGANIZATION,
                'icon' => 'heart-handshake',
                'color' => 'amber',
                'description' => 'Separate affiliated corporations such as Catholic Charities, Catholic Housing, or Catholic Cemeteries.',
                'is_system' => true,
            ],
            [
                'name' => 'Foundation',
                'slug' => self::SLUG_FOUNDATION,
                'base_entity' => self::BASE_ORGANIZATION,
                'icon' => 'landmark',
                'color' => 'teal',
                'description' => 'Independent endowments and charitable foundations aligned with the diocese.',
                'is_system' => true,
            ],
            [
                'name' => 'Council',
                'slug' => self::SLUG_COUNCIL,
                'base_entity' => self::BASE_ORGANIZATION,
                'icon' => 'users',
                'color' => 'indigo',
                'description' => 'Consultative diocesan councils (Finance, Presbyteral, Pastoral) and affiliated councils such as SVDP.',
                'is_system' => true,
            ],
            [
                'name' => 'Seminary',
                'slug' => self::SLUG_SEMINARY,
                'base_entity' => self::BASE_ORGANIZATION,
                'icon' => 'book-open',
                'color' => 'violet',
                'description' => 'Diocesan or regional seminaries and houses of priestly formation.',
                'is_system' => true,
            ],
            [
                'name' => 'Healthcare System',
                'slug' => self::SLUG_HEALTHCARE,
                'base_entity' => self::BASE_ORGANIZATION,
                'icon' => 'hospital',
                'color' => 'rose',
                'description' => 'Catholic hospitals, clinics, and affiliated healthcare systems.',
                'is_system' => true,
            ],
            [
                'name' => 'Parish Cluster / Family',
                'slug' => self::SLUG_PARISH_CLUSTER,
                'base_entity' => self::BASE_ORGANIZATION,
                'icon' => 'layers',
                'color' => 'sky',
                'description' => 'Transitional groupings, clusters, or families of parishes sharing clergy and staff.',
                'is_system' => true,
            ],
            [
                'name' => 'Mission / Shrine / Pilgrimage Site',
                'slug' => self::SLUG_SACRED_SITE,
                'base_entity' => self::BASE_ORGANIZATION,
                'icon' => 'compass',
                'color' => 'amber',
                'description' => 'Mission churches, chapels, oratories, shrines, and pilgrimage centers.',
                'is_system' => true,
            ],
            [
                'name' => 'St. Vincent de Paul',
                'slug' => self::SLUG_SVDP,
                'base_entity' => self::BASE_ORGANIZATION,
                'icon' => 'heart-handshake',
                'color' => 'cyan',
                'description' => 'Society of St. Vincent de Paul (SVdP) parish conferences, district councils, and diocesan councils.',
                'is_system' => true,
            ],
            [
                'name' => 'Apostolate',
                'slug' => self::SLUG_APOSTOLATE,
                'base_entity' => self::BASE_ORGANIZATION,
                'icon' => 'sparkles',
                'color' => 'indigo',
                'description' => 'Associations of the Christian faithful, approved lay ministries, ecclesial movements, and apostolates.',
                'is_system' => true,
            ],
            [
                'name' => 'Department',
                'slug' => self::SLUG_DEPARTMENT,
                'base_entity' => self::BASE_ORGANIZATION,
                'icon' => 'folder',
                'color' => 'blue',
                'description' => 'Chancery and diocesan departments operating within a secretariat or office.',
                'is_system' => true,
            ],
            [
                'name' => 'Secretariat',
                'slug' => self::SLUG_SECRETARIAT,
                'base_entity' => self::BASE_ORGANIZATION,
                'icon' => 'landmark',
                'color' => 'purple',
                'description' => 'Diocesan or archdiocesan secretariats overseeing grouped offices, departments, and ministries.',
                'is_system' => true,
            ],
        ];

        foreach ($defaults as $default) {
            self::withoutGlobalScope(TenantScope::class)->updateOrCreate(
                ['jurisdiction_id' => $jurisdiction->id, 'slug' => $default['slug']],
                array_merge($default, ['jurisdiction_id' => $jurisdiction->id])
            );
        }
    }
}
