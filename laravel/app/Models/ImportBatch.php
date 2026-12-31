<?php

namespace App\Models;

use App\Observers\TenantObserver;
use App\Scopes\TenantScope;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ImportBatch extends Model
{
    use HasFactory;

    public const ENTITY_CONTACT = 'contact';

    public const ENTITY_ORGANIZATION = 'organization';

    public const ENTITY_CLERGY = 'clergy';

    public const ENTITY_TYPES = [
        self::ENTITY_CONTACT,
        self::ENTITY_ORGANIZATION,
        self::ENTITY_CLERGY,
    ];

    public const STATUS_REVIEW = 'review';

    public const STATUS_COMMITTED = 'committed';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'jurisdiction_id',
        'created_by',
        'entity_type',
        'source_type',
        'filename',
        'status',
        'ai_used',
        'column_mapping',
        'total_rows',
        'ready_rows',
        'duplicate_rows',
        'imported_rows',
    ];

    protected $casts = [
        'ai_used' => 'boolean',
        'column_mapping' => 'array',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope);
        static::observe(TenantObserver::class);
    }

    public function rows(): HasMany
    {
        return $this->hasMany(ImportRow::class)->orderBy('row_number');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function refreshCounts(): void
    {
        $this->forceFill([
            'total_rows' => $this->rows()->count(),
            'ready_rows' => $this->rows()->where('status', ImportRow::STATUS_READY)->count(),
            'duplicate_rows' => $this->rows()->where('status', ImportRow::STATUS_DUPLICATE)->count(),
            'imported_rows' => $this->rows()->where('status', ImportRow::STATUS_IMPORTED)->count(),
        ])->save();
    }
}
