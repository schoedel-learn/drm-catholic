<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Jurisdiction extends Model
{
    use HasFactory;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'name',
        'type',
        'province',
        'region',
        'state',
        'city',
        'established',
        'bishop',
        'website',
        'email',
        'secondary_email',
        'phone',
        'secondary_phone',
        'address',
        'is_external',
        'locked',
    ];

    protected $casts = [
        'address' => 'array',
        'established' => 'date',
        'is_external' => 'boolean',
        'locked' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $model): void {
            if (! $model->getKey()) {
                $model->setAttribute($model->getKeyName(), (string) Str::uuid());
            }
        });
    }

    public function organizations(): HasMany
    {
        return $this->hasMany(Organization::class);
    }

    public function scopeInRegion(Builder $query, string $region): Builder
    {
        return $query->where('region', $region);
    }

    public function scopeInProvince(Builder $query, string $province): Builder
    {
        return $query->where('province', $province);
    }
}
