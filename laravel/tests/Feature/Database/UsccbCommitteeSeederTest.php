<?php

namespace Tests\Feature\Database;

use App\Models\Jurisdiction;
use App\Models\Organization;
use Database\Seeders\UsccbCommitteeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UsccbCommitteeSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_seeds_usccb_root_and_39_committee_organizations_idempotently(): void
    {
        $this->seed(UsccbCommitteeSeeder::class);
        $this->seed(UsccbCommitteeSeeder::class);

        $usccb = Jurisdiction::where('type', 'conference')->sole();
        $this->assertTrue((bool) $usccb->is_external);

        $orgs = Organization::withoutGlobalScopes()
            ->where('jurisdiction_id', $usccb->id)
            ->get();

        // 1 root + 39 bodies (Executive, Admin, General Secretariat, 17 Standing, 17 Sub, NRB, NAC)
        $this->assertSame(40, $orgs->count());

        $doctrine = $orgs->firstWhere('name', 'Doctrine');
        $this->assertNotNull($doctrine);
        $this->assertSame('standing_committee', $doctrine->custom_data['committee_type']);
        $this->assertSame('usccb_doctrine', $doctrine->custom_data['usccb_slug']);

        $healthCareSub = $orgs->firstWhere('name', 'Subcommittee on Health Care Issues');
        $this->assertNotNull($healthCareSub);
        $this->assertSame('usccb_doctrine', $healthCareSub->custom_data['parent_slug']);
    }
}
