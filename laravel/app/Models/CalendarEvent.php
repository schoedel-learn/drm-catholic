<?php

namespace App\Models;

use App\Observers\TenantObserver;
use App\Scopes\TenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CalendarEvent extends Model
{
    protected $table = 'calendar_events';

    protected $fillable = [
        'jurisdiction_id',
        'title',
        'description',
        'start_at',
        'end_at',
        'all_day',
        'location',
        'category',
        'color',
        'created_by',
    ];

    protected $casts = [
        'start_at' => 'datetime',
        'end_at' => 'datetime',
        'all_day' => 'boolean',
    ];

    /**
     * Default colors per category.
     */
    public const CATEGORY_COLORS = [
        'sacramental' => '#6f42c1', // purple
        'formation' => '#0d6efd', // blue
        'parish' => '#198754', // green
        'diocesan' => '#4F46E5', // indigo (brand primary)
        'staff' => '#fd7e14', // orange
    ];

    public const CATEGORIES = ['sacramental', 'formation', 'parish', 'diocesan', 'staff'];

    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope);
        static::observe(TenantObserver::class);
    }

    // ── Relationships ──

    public function jurisdiction(): BelongsTo
    {
        return $this->belongsTo(Jurisdiction::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function attendees(): HasMany
    {
        return $this->hasMany(CalendarEventAttendee::class, 'calendar_event_id');
    }

    // ── Scopes ──

    public function scopeForDateRange($query, string $start, string $end)
    {
        return $query->where(function ($q) use ($start, $end) {
            // Events that overlap the range
            $q->where('start_at', '<=', $end)
                ->where(function ($q2) use ($start) {
                    $q2->where('end_at', '>=', $start)
                        ->orWhere(function ($q3) use ($start) {
                            $q3->whereNull('end_at')
                                ->where('start_at', '>=', $start);
                        });
                });
        })->orderBy('start_at');
    }

    public function scopeByCategory($query, string $category)
    {
        return $query->where('category', $category);
    }

    public function scopeUpcoming($query, int $limit = 5)
    {
        return $query->where('start_at', '>=', now())
            ->orderBy('start_at')
            ->limit($limit);
    }

    // ── Serialization ──

    /**
     * Convert to FullCalendar event format.
     */
    public function toFullCalendarEvent(): array
    {
        $color = $this->color ?? (self::CATEGORY_COLORS[$this->category] ?? '#405189');

        $event = [
            'id' => $this->id,
            'title' => $this->title,
            'start' => $this->all_day
                ? $this->start_at->toDateString()
                : $this->start_at->toIso8601String(),
            'allDay' => $this->all_day,
            'backgroundColor' => $color,
            'borderColor' => $color,
            'extendedProps' => [
                'type' => 'event',
                'category' => $this->category,
                'description' => $this->description,
                'location' => $this->location,
                'created_by' => $this->created_by,
                'end_date_inclusive' => $this->end_at?->toDateString(),
                'attendees_count' => isset($this->attendees_count) ? (int) $this->attendees_count : null,
                'attended_count' => isset($this->attended_count) ? (int) $this->attended_count : null,
            ],
        ];

        if ($this->end_at) {
            $event['end'] = $this->all_day
                ? $this->end_at->copy()->addDay()->toDateString() // FullCalendar exclusive end for all-day
                : $this->end_at->toIso8601String();
        }

        return $event;
    }
}
