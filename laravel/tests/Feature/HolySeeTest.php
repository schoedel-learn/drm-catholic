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

    public function test_correspondence_on_holy_see_institution_is_strictly_private_per_diocese(): void
    {
        $this->seed(HolySeeSeeder::class);
        [$userA, $dioceseA] = $this->createBoundDiocese('Diocese A');
        [$userB, $dioceseB] = $this->createBoundDiocese('Diocese B');

        $dicasteryBishops = Organization::withoutGlobalScope(TenantScope::class)
            ->where('name', 'Dicastery for Bishops')
            ->firstOrFail();

        // Diocese A logs a private letter and an open task
        $this->actingAs($userA)
            ->post(route('activities.store'), [
                'subject_type' => 'holy_see_org',
                'subject_id' => $dicasteryBishops->id,
                'type' => 'email',
                'title' => 'Quinquennial Ad Limina Dossier',
                'body' => 'Submitted draft dossier for Diocese A.',
            ])
            ->assertRedirect();

        $this->actingAs($userA)
            ->post(route('activities.store'), [
                'subject_type' => 'holy_see_org',
                'subject_id' => $dicasteryBishops->id,
                'type' => 'task',
                'title' => 'Confirm Roman translation receipt',
                'body' => 'Follow up with the Nunciature regarding receipt.',
                'due_at' => now()->addDays(7)->toDateString(),
            ])
            ->assertRedirect();

        // Diocese B logs its own private note
        $this->actingAs($userB)
            ->post(route('activities.store'), [
                'subject_type' => 'holy_see_org',
                'subject_id' => $dicasteryBishops->id,
                'type' => 'note',
                'title' => 'Diocese B Confidential Memo',
                'body' => 'Internal memo only for Diocese B.',
            ])
            ->assertRedirect();

        // Diocese A sees only Diocese A's 2 entries
        $this->actingAs($userA)
            ->get(route('holy-see.show', $dicasteryBishops->id))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('HolySee/Show')
                ->has('activities', 2)
                ->where('institution.name', 'Dicastery for Bishops')
            );

        // Diocese B sees only Diocese B's 1 entry
        $this->actingAs($userB)
            ->get(route('holy-see.show', $dicasteryBishops->id))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('HolySee/Show')
                ->has('activities', 1)
                ->where('activities.0.title', 'Diocese B Confidential Memo')
            );

        // Verify activity rows carry each tenant's jurisdiction_id
        $this->assertSame(
            2,
            Activity::withoutGlobalScopes()->where('jurisdiction_id', $dioceseA->id)->count()
        );
        $this->assertSame(
            1,
            Activity::withoutGlobalScopes()->where('jurisdiction_id', $dioceseB->id)->count()
        );

        // Diocese A's dashboard openTasks links back to /holy-see/institutions/{id}
        $this->actingAs($userA)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('openTasks', 1)
                ->where('openTasks.0.subject_label', 'Dicastery for Bishops')
                ->where('openTasks.0.subject_url', route('holy-see.show', $dicasteryBishops->id))
            );

        // Diocese B's dashboard has no leaked tasks from Diocese A
        $this->actingAs($userB)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('openTasks', 0)
            );
    }
}
