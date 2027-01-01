<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Jurisdiction;
use App\Models\Organization;
use App\Models\User;
use App\Scopes\TenantScope;
use Database\Seeders\HolySeeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class HolySeeTest extends TestCase
{
    use RefreshDatabase;

    private function createBoundDiocese(string $name): array
    {
        $jurisdiction = Jurisdiction::factory()->create(['name' => $name]);
        $user = User::factory()->withPersonalTeam()->create();
        $user->currentTeam->forceFill(['jurisdiction_id' => $jurisdiction->id])->save();
        $user->refresh();

        return [$user, $jurisdiction];
    }

    public function test_seeder_is_idempotent_and_marks_holy_see_locked_and_external(): void
    {
        $this->seed(HolySeeSeeder::class);
        $this->seed(HolySeeSeeder::class);

        $holySee = Jurisdiction::where('type', 'holy_see')->first();
        $this->assertNotNull($holySee);
        $this->assertTrue($holySee->is_external);
        $this->assertTrue($holySee->locked);
        $this->assertSame('Pope Leo XIV', $holySee->bishop);

        $curiaCount = Organization::withoutGlobalScope(TenantScope::class)
            ->where('jurisdiction_id', $holySee->id)
            ->count();
        $this->assertSame(29, $curiaCount);
    }

    public function test_seeder_matches_by_curia_slug_on_rename_and_prunes_stale_entries(): void
    {
        $this->seed(HolySeeSeeder::class);

        $holySee = Jurisdiction::where('type', 'holy_see')->firstOrFail();

        // Simulate a renamed institution whose stable curia_slug matches an existing DB row
        $bishops = Organization::withoutGlobalScope(TenantScope::class)
            ->where('jurisdiction_id', $holySee->id)
            ->where('name', 'Dicastery for Bishops')
            ->firstOrFail();
        $originalId = $bishops->id;
        $bishops->update(['name' => 'Old Name for Bishops Dicastery']);

        // Simulate a removed/stale institution no longer present in holy_see_curia.json
        $stale = Organization::withoutGlobalScope(TenantScope::class)->create([
            'jurisdiction_id' => $holySee->id,
            'name' => 'Obsolete Pontifical Commission',
            'custom_data' => ['curia_slug' => 'obsolete_commission', 'curia_group' => 'office'],
        ]);

        // Re-running the seeder updates the renamed row in place and deletes the stale row
        $this->seed(HolySeeSeeder::class);

        $restored = Organization::withoutGlobalScope(TenantScope::class)->find($originalId);
        $this->assertNotNull($restored);
        $this->assertSame('Dicastery for Bishops', $restored->name);
        $this->assertNull(Organization::withoutGlobalScope(TenantScope::class)->find($stale->id));
        $this->assertSame(
            29,
            Organization::withoutGlobalScope(TenantScope::class)->where('jurisdiction_id', $holySee->id)->count()
        );
    }

    public function test_holy_see_pages_expose_catalog_source_metadata(): void
    {
        $this->seed(HolySeeSeeder::class);
        [$user] = $this->createBoundDiocese('Diocese of St. Jude');

        $dicasteryBishops = Organization::withoutGlobalScope(TenantScope::class)
            ->where('name', 'Dicastery for Bishops')
            ->firstOrFail();

        $this->actingAs($user)
            ->get(route('holy-see.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('HolySee/Index')
                ->where('catalogMeta.source_url', 'https://www.vatican.va/roman_curia/index.htm')
            );

        $this->actingAs($user)
            ->get(route('holy-see.show', $dicasteryBishops->id))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('HolySee/Show')
                ->where('institution.source_url', 'https://www.vatican.va/roman_curia/index.htm')
            );
    }

    public function test_holy_see_institutions_do_not_appear_in_local_organizations_or_dioceses(): void
    {
        $this->seed(HolySeeSeeder::class);
        [$userA] = $this->createBoundDiocese('Diocese of St. Jude');

        $this->actingAs($userA)
            ->get(route('organizations.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Organizations/Index')
                ->where('organizations.total', 0)
            );

        $this->actingAs($userA)
            ->get(route('jurisdictions.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Jurisdictions/Index')
                ->where('counts.total', 1)
            );
    }

    public function test_holy_see_institutions_are_read_only_and_reject_correspondence_logging(): void
    {
        $this->seed(HolySeeSeeder::class);
        [$userA] = $this->createBoundDiocese('Diocese A');

        $institutions = Organization::withoutGlobalScope(TenantScope::class)
            ->whereIn('name', [
                'Office of the Supreme Pontiff',
                'Apostolic Nunciature to the United States',
                'Dicastery for Bishops',
            ])
            ->get();

        $this->assertCount(3, $institutions);

        foreach ($institutions as $institution) {
            $this->actingAs($userA)
                ->post(route('activities.store'), [
                    'subject_type' => 'holy_see_org',
                    'subject_id' => $institution->id,
                    'type' => 'email',
                    'title' => 'Formal Letter',
                    'body' => 'Should be rejected.',
                ])
                ->assertSessionHasErrors('subject_type');

            $this->actingAs($userA)
                ->get(route('holy-see.show', $institution->id))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('HolySee/Show')
                    ->where('institution.name', $institution->name)
                    ->missing('activities')
                    ->missing('teamMembers')
                    ->missing('userPermissions')
                );
        }

        $this->assertSame(0, Activity::withoutGlobalScopes()->count());

        $this->actingAs($userA)
            ->get(route('holy-see.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('HolySee/Index')
                ->where('institutions', fn ($items) => collect($items)->every(
                    fn ($item) => ! array_key_exists('correspondence_count', $item)
                ))
            );
    }

    public function test_cardinals_in_holy_see_directory_have_accurate_canonical_orders(): void
    {
        $this->seed(HolySeeSeeder::class);
        [$user] = $this->createBoundDiocese('Diocese of St. Jude');

        $this->actingAs($user)
            ->get(route('holy-see.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('HolySee/Index')
                ->has('cardinals', 13)
                ->where('cardinals', function ($cardinals) {
                    $byName = collect($cardinals)->keyBy('name');
                    $validOrders = ['cardinal_bishop', 'cardinal_priest', 'cardinal_deacon'];

                    return $byName->every(fn ($c) => in_array($c['order'] ?? null, $validOrders, true))
                        && ($byName->get('Cardinal Pietro Parolin')['order'] ?? null) === 'cardinal_bishop'
                        && ($byName->get('Cardinal Blase J. Cupich')['order'] ?? null) === 'cardinal_priest'
                        && ($byName->get('Cardinal Kevin J. Farrell')['order'] ?? null) === 'cardinal_deacon';
                })
            );
    }
}
