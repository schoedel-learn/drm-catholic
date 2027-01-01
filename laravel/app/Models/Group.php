<?php

namespace App\Models;

use App\Observers\TenantObserver;
use App\Scopes\TenantScope;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Group extends Model
{
    use HasUuids;

    public const TYPE_DEANERY = 'deanery';

    public const TYPE_COUNCIL = 'council';

    public const TYPE_COMMITTEE = 'committee';

    public const TYPE_BOARD = 'board';

    public const TYPE_MINISTRY_LIST = 'ministry_list';

    public const TYPE_COHORT = 'cohort';

    public const TYPE_LABELS = [
        self::TYPE_DEANERY => 'Deanery / Vicariate',
        self::TYPE_COUNCIL => 'Council',
        self::TYPE_COMMITTEE => 'Committee',
        self::TYPE_BOARD => 'Board',
        self::TYPE_MINISTRY_LIST => 'Ministry List',
        self::TYPE_COHORT => 'Formation Cohort',
    ];

    public const COLORS = ['indigo', 'blue', 'emerald', 'amber', 'purple', 'rose', 'slate'];

    protected $fillable = [
        'jurisdiction_id',
        'name',
        'slug',
        'type',
        'description',
        'color',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope);
        static::observe(TenantObserver::class);

        static::creating(function (self $group): void {
            if (empty($group->slug)) {
                $base = Str::slug($group->name) ?: 'group';
                $slug = $base;
                $counter = 2;

                while (self::withoutGlobalScopes()
                    ->where('jurisdiction_id', $group->jurisdiction_id)
                    ->where('slug', $slug)
                    ->exists()
                ) {
                    $slug = "{$base}-{$counter}";
                    $counter++;
                }

                $group->slug = $slug;
            }
        });
    }

    public function jurisdiction(): BelongsTo
    {
        return $this->belongsTo(Jurisdiction::class);
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(GroupMembership::class);
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPE_LABELS[$this->type] ?? Str::headline($this->type);
    }
}
