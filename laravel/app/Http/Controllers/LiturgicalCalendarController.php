<?php

namespace App\Http\Controllers;

use App\Models\CalendarEvent;
use App\Models\Group;
use App\Models\LiturgicalCalendarEvent;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

class LiturgicalCalendarController extends Controller
{
    /**
     * Full calendar page view (Inertia/Vue).
     */
    public function index(Request $request): Response
    {
        $todayEvent = LiturgicalCalendarEvent::getToday();
        $team = $request->user()->currentTeam;

        return Inertia::render('Calendar/Index', [
            'todayEvent' => $todayEvent ? $todayEvent->toTodayCard() : null,
            'lothRanges' => $this->getLothRanges(),
            'categories' => CalendarEvent::CATEGORIES,
            'categoryColors' => CalendarEvent::CATEGORY_COLORS,
            'groups' => Group::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'type']),
            'organizations' => Organization::query()->orderBy('name')->get(['id', 'name']),
            'userPermissions' => [
                'canCreate' => $team ? $request->user()->hasTeamPermission($team, 'create') : false,
                'canUpdate' => $team ? $request->user()->hasTeamPermission($team, 'update') : false,
                'canDelete' => $team ? $request->user()->hasTeamPermission($team, 'delete') : false,
            ],
        ]);
    }

    /**
     * FullCalendar JSON event feed.
     *
     * GET /api/liturgical-calendar/events?start=&end=&overlay=true
     */
    public function events(Request $request): JsonResponse
    {
        // If overlay is explicitly disabled, return empty
        $overlay = filter_var($request->query('overlay', 'true'), FILTER_VALIDATE_BOOLEAN);
        if (! $overlay) {
            return response()->json([]);
        }

        $start = $request->query('start');
        $end = $request->query('end');

        if (! $start || ! $end) {
            return response()->json(['error' => 'start and end parameters required'], 400);
        }

        $events = LiturgicalCalendarEvent::forDateRange($start, $end)->get();

        return response()->json(
            $events->map(fn ($e) => $e->toFullCalendarEvent())->values()
        );
    }

    /**
     * Today's liturgical event for the Today's Liturgy card.
     *
     * GET /api/liturgical-calendar/today
     */
    public function today(): JsonResponse
    {
        $event = LiturgicalCalendarEvent::getToday();

        if (! $event) {
            return response()->json([
                'date' => today()->toDateString(),
                'title' => 'No liturgical data available',
                'rank' => 'weekday',
                'rank_icon' => '·',
                'color' => 'green',
                'color_hex' => '#198754',
                'season' => 'ordinary_time',
                'readings' => null,
                'notes' => null,
                'loth_volume' => null,
            ]);
        }

        return response()->json($event->toTodayCard());
    }

    private function getLothRanges(): array
    {
        $year = now()->year;

        foreach ([$year, $year + 1, $year - 1, 2026, 2027, 2028] as $candidateYear) {
            $path = database_path("seeders/data/loth_volumes_{$candidateYear}.json");
            if (file_exists($path)) {
                $cacheKey = "loth_ranges:{$candidateYear}:".filemtime($path);

                return Cache::rememberForever($cacheKey, function () use ($path) {
                    $data = json_decode(file_get_contents($path), true);

                    return $data['ranges'] ?? [];
                });
            }
        }

        return [];
    }
}
