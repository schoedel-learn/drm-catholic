<?php

namespace App\Http\Controllers;

use App\Models\CalendarEvent;
use App\Models\Clergy;
use App\Models\Contact;
use App\Models\EntityType;
use App\Models\Form;
use App\Models\FormSubmission;
use App\Models\LiturgicalCalendarEvent;
use App\Models\Organization;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $jurisdiction = $request->user()->currentTeam?->jurisdiction;

        $metrics = [
            'contacts' => Contact::query()->count(),
            'organizations' => Organization::query()->count(),
            'parishes' => Organization::query()
                ->whereHas('entityType', fn ($q) => $q->where('slug', EntityType::SLUG_PARISH))
                ->count(),
            'clergy' => Clergy::query()
                ->whereHas('contact')
                ->where('status', Clergy::STATUS_ACTIVE)
                ->count(),
            'forms' => Form::query()->where('is_active', true)->count(),
            'submissions' => FormSubmission::query()
                ->whereHas('form')
                ->count(),
        ];

        $todayEvent = LiturgicalCalendarEvent::getToday();

        $upcomingEvents = CalendarEvent::query()
            ->upcoming(5)
            ->get()
            ->map(fn (CalendarEvent $event) => [
                'id' => $event->id,
                'title' => $event->title,
                'start_at' => $event->start_at->toIso8601String(),
                'all_day' => $event->all_day,
                'location' => $event->location,
                'category' => $event->category,
                'color' => $event->color ?? (CalendarEvent::CATEGORY_COLORS[$event->category] ?? '#4F46E5'),
            ]);

        return Inertia::render('Dashboard', [
            'diocese' => $jurisdiction ? [
                'name' => $jurisdiction->name,
                'city' => $jurisdiction->city,
                'state' => $jurisdiction->state,
                'bishop' => $jurisdiction->bishop,
            ] : null,
            'metrics' => $metrics,
            'todayLiturgy' => $todayEvent ? $todayEvent->toTodayCard() : null,
            'upcomingEvents' => $upcomingEvents,
        ]);
    }
}
