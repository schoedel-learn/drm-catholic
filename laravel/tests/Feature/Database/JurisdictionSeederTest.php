<?php

namespace Tests\Feature\Database;

use App\Models\Jurisdiction;
use Database\Seeders\JurisdictionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class JurisdictionSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_seeds_196_usccb_jurisdictions_with_regions(): void
    {
        $this->seed(JurisdictionSeeder::class);

        $this->assertSame(196, Jurisdiction::count());
        $this->assertSame(34, Jurisdiction::where('type', 'archdiocese')->count());
        $this->assertSame(144, Jurisdiction::where('type', 'diocese')->count());
        $this->assertSame(2, Jurisdiction::where('type', 'archeparchy')->count());
        $this->assertSame(16, Jurisdiction::where('type', 'eparchy')->count());

        $this->assertSame(19, Jurisdiction::inRegion('Region X')->count());
        $this->assertSame(18, Jurisdiction::inRegion('Region XV')->count());

        $saltLake = Jurisdiction::where('name', 'Diocese of Salt Lake City')->first();
        $this->assertNotNull($saltLake);
        $this->assertSame('Las Vegas', $saltLake->province);
        $this->assertSame('Region XIII', $saltLake->region);

        $galvestonHouston = Jurisdiction::where('name', 'Archdiocese of Galveston-Houston')->first();
        $this->assertNotNull($galvestonHouston);
        $this->assertSame('Region X', $galvestonHouston->region);
    }

    public function test_seeder_is_idempotent(): void
    {
        $this->seed(JurisdictionSeeder::class);
        $this->seed(JurisdictionSeeder::class);

        $this->assertSame(196, Jurisdiction::count());
    }
}
