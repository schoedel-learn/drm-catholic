<?php

namespace App\Models;

use App\Observers\TenantObserver;
use App\Scopes\TenantScope;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ImportRow extends Model
{
    use HasFactory;

    public const STATUS_READY = 'ready';

    public const STATUS_DUPLICATE = 'duplicate';

    public const STATUS_NEEDS_REVIEW = 'needs_review';

    public const STATUS_SKIPPED = 'skipped';

    public const STATUS_IMPORTED = 'imported';

    protected $fillable = [
        'jurisdiction_id',
        'import_batch_id',
        'row_number',
        'raw_data',
        'mapped_data',
        'status',
        'duplicate_match_id',
        'issues',
        'created_record_id',
    ];

    protected $casts = [
        'raw_data' => 'array',
        'mapped_data' => 'array',
        'issues' => 'array',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope);
        static::observe(TenantObserver::class);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(ImportBatch::class, 'import_batch_id');
    }
}
