<?php

namespace Tests\Feature;

use App\Models\LiturgicalCalendarEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LiturgicalCalendarTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Seed some test liturgical events.
     */
    private function seedTestEvents(): void
    {
        LiturgicalCalendarEvent::create([
            'date' => '2026-01-01',
            'title' => 'SOLEMNITY OF MARY, THE HOLY MOTHER OF GOD',
            'rank' => 'solemnity',
            'color' => 'white',
            'color_hex' => '#f8f9fa',
            'season' => 'christmas',
            'year' => 2026,
            'readings' => ['citations' => ['Nm 6:22-27', 'Gal 4:4-7', 'Lk 2:16-21'], 'lectionary_numbers' => [18]],
            'notes' => ['Holy Day of Obligation'],
            'metadata' => ['loth_volume' => 'I', 'holy_day_of_obligation' => true, 'rank_priority' => 1],
        ]);

        LiturgicalCalendarEvent::create([
            'date' => '2026-01-02',
            'title' => 'Saints Basil the Great and Gregory Nazianzen',
            'rank' => 'memorial',
            'color' => 'white',
            'color_hex' => '#f8f9fa',
            'season' => 'christmas',
            'year' => 2026,
            'readings' => ['citations' => ['1 Jn 2:22-28', 'Jn 1:19-28'], 'lectionary_numbers' => [205]],
            'notes' => null,
            'metadata' => ['loth_volume' => 'I', 'holy_day_of_obligation' => false, 'rank_priority' => 3],
        ]);

        LiturgicalCalendarEvent::create([
            'date' => '2026-03-15',
            'title' => 'THIRD SUNDAY OF LENT',
            'rank' => 'solemnity',
            'color' => 'violet',
            'color_hex' => '#6f42c1',
            'season' => 'lent',
            'year' => 2026,
            'readings' => ['citations' => ['Ex 3:1-8a, 13-15', '1 Cor 10:1-6, 10-12', 'Lk 13:1-9'], 'lectionary_numbers' => [30]],
            'notes' => null,
            'metadata' => ['loth_volume' => 'II', 'holy_day_of_obligation' => false, 'rank_priority' => 1],
        ]);
    }

    public function test_events_endpoint_returns_fullcalendar_format(): void
    {
        $this->seedTestEvents();

        $response = $this->actingAs($this->createUser())
            ->getJson('/api/liturgical-calendar/events?start=2026-01-01&end=2026-01-31&overlay=true');

        $response->assertOk()
            ->assertJsonCount(2) // 2 events in January
            ->assertJsonStructure([
                '*' => ['title', 'start', 'color', 'textColor', 'extendedProps' => ['rank', 'season', 'color_name']],
            ]);
    }

    public function test_events_overlay_false_returns_empty(): void
    {
        $this->seedTestEvents();

        $response = $this->actingAs($this->createUser())
            ->getJson('/api/liturgical-calendar/events?start=2026-01-01&end=2026-12-31&overlay=false');

        $response->assertOk()
            ->assertJsonCount(0);
    }

    public function test_today_endpoint_returns_card_data(): void
    {
        LiturgicalCalendarEvent::create([
            'date' => today()->toDateString(),
            'title' => 'Test Feast Day',
            'rank' => 'feast',
            'color' => 'red',
            'color_hex' => '#dc3545',
            'season' => 'ordinary_time',
            'year' => now()->year,
            'readings' => ['citations' => ['Acts 1:1-5'], 'lectionary_numbers' => [100]],
            'notes' => null,
            'metadata' => ['loth_volume' => 'III', 'rank_priority' => 2],
        ]);

        $response = $this->actingAs($this->createUser())
            ->getJson('/api/liturgical-calendar/today');

        $response->assertOk()
            ->assertJsonFragment(['title' => 'Test Feast Day'])
            ->assertJsonStructure(['date', 'title', 'rank', 'rank_icon', 'color', 'color_hex', 'season', 'readings', 'loth_volume']);
    }

    public function test_date_range_filtering(): void
    {
        $this->seedTestEvents();

        // Only March events
        $response = $this->actingAs($this->createUser())
            ->getJson('/api/liturgical-calendar/events?start=2026-03-01&end=2026-03-31&overlay=true');

        $response->assertOk()
            ->assertJsonCount(1);
    }

    public function test_events_requires_auth(): void
    {
        $response = $this->getJson('/api/liturgical-calendar/events?start=2026-01-01&end=2026-12-31&overlay=true');

        $response->assertUnauthorized();
    }

    public function test_seeded_2027_and_2028_through_easter_octave_data_files_are_complete(): void
    {
        $dataDir = database_path('seeders/data');
        $events2027 = json_decode(file_get_contents($dataDir.'/liturgical_2027.json'), true);
        $events2028 = json_decode(file_get_contents($dataDir.'/liturgical_2028.json'), true);

        $this->assertCount(364, $events2027);
        $this->assertSame('2026-11-29', $events2027[0]['date']);
        $this->assertSame('2027-11-27', $events2027[count($events2027) - 1]['date']);

        $this->assertCount(148, $events2028);
        $this->assertSame('2027-11-28', $events2028[0]['date']);
        $this->assertSame('2028-04-23', $events2028[count($events2028) - 1]['date']);

        $byDate2028 = collect($events2028)->keyBy('date');
        $this->assertSame('2028-02-29', $byDate2028['2028-02-29']['date']);
        $this->assertSame('Ash Wednesday', $byDate2028['2028-03-01']['title']);
        $this->assertStringContainsString('SAINT JOSEPH', $byDate2028['2028-03-20']['title']);
        $this->assertStringContainsString('EASTER SUNDAY', $byDate2028['2028-04-16']['title']);
        $this->assertStringContainsString('Divine Mercy Sunday', $byDate2028['2028-04-23']['title']);
        $this->assertFalse($byDate2028['2028-01-01']['metadata']['holy_day_of_obligation']);
        $this->assertTrue($byDate2028['2027-12-08']['metadata']['us_proper_calendar']);
    }

    /**
     * Create a test user.
     */
    private function createUser()
    {
        return User::factory()->create();
    }
}
