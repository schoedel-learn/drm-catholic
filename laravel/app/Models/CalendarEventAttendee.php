<?php

namespace App\Models;

use App\Observers\TenantObserver;
use App\Scopes\TenantScope;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CalendarEventAttendee extends Model
{
    use HasUuids;

    protected $table = 'calendar_event_attendees';

    public const STATUS_INVITED = 'invited';

    public const STATUS_RSVP_YES = 'rsvp_yes';

    public const STATUS_ATTENDED = 'attended';

    public const STATUS_ABSENT = 'absent';

    public const STATUSES = [
        self::STATUS_INVITED,
        self::STATUS_RSVP_YES,
        self::STATUS_ATTENDED,
        self::STATUS_ABSENT,
    ];

    protected $fillable = [
        'jurisdiction_id',
        'calendar_event_id',
        'contact_id',
        'status',
        'checked_in_at',
        'notes',
    ];

    protected $casts = [
        'checked_in_at' => 'datetime',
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

    public function event(): BelongsTo
    {
        return $this->belongsTo(CalendarEvent::class, 'calendar_event_id');
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }
}
