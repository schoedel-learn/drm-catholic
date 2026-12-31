<?php

namespace App\Models;

use App\Observers\TenantObserver;
use App\Scopes\TenantScope;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Activity extends Model
{
    use HasFactory;

    public const TYPE_NOTE = 'note';

    public const TYPE_CALL = 'call';

    public const TYPE_EMAIL = 'email';

    public const TYPE_MEETING = 'meeting';

    public const TYPE_VISIT = 'visit';

    public const TYPE_TASK = 'task';

    public const TYPES = [
        self::TYPE_NOTE,
        self::TYPE_CALL,
        self::TYPE_EMAIL,
        self::TYPE_MEETING,
        self::TYPE_VISIT,
        self::TYPE_TASK,
    ];

    public const SUBJECT_MAP = [
        'contact' => Contact::class,
        'organization' => Organization::class,
        'clergy' => Clergy::class,
    ];

    protected $fillable = [
        'jurisdiction_id',
        'subject_type',
        'subject_id',
        'type',
        'title',
        'body',
        'occurred_at',
        'due_at',
        'completed_at',
        'is_pinned',
        'created_by',
        'assigned_to',
    ];

    protected $casts = [
        'occurred_at' => 'datetime',
        'due_at' => 'datetime',
        'completed_at' => 'datetime',
        'is_pinned' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope);
        static::observe(TenantObserver::class);
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function jurisdiction(): BelongsTo
    {
        return $this->belongsTo(Jurisdiction::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function scopeTimelineOrder($query)
    {
        return $query->orderByDesc('is_pinned')
            ->orderByDesc('occurred_at')
            ->orderByDesc('id');
    }

    public function scopeOpenTasks($query)
    {
        return $query->where('type', self::TYPE_TASK)
            ->whereNull('completed_at')
            ->orderByRaw('CASE WHEN due_at IS NULL THEN 1 ELSE 0 END')
            ->orderBy('due_at')
            ->orderByDesc('created_at');
    }

    public function toTimelineArray(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'title' => $this->title,
            'body' => $this->body,
            'occurred_at' => $this->occurred_at?->toIso8601String(),
            'due_at' => $this->due_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'is_pinned' => (bool) $this->is_pinned,
            'is_overdue' => $this->type === self::TYPE_TASK
                && is_null($this->completed_at)
                && $this->due_at !== null
                && $this->due_at->isPast(),
            'creator_name' => $this->creator?->name,
            'assignee_name' => $this->assignee?->name,
            'assigned_to' => $this->assigned_to,
        ];
    }
}
