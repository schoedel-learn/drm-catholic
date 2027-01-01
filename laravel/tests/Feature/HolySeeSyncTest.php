<?php

namespace Tests\Feature;

use App\Services\HolySee\HolySeeCatalogSyncService;
use App\Services\HolySee\HolySeeCatalogValidator;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class HolySeeSyncTest extends TestCase
{
    private function tmpJsonPath(array $data): string
    {
        $path = tempnam(sys_get_temp_dir(), 'holy_see_test_').'.json';
        file_put_contents($path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        return $path;
    }

    public function test_official_url_allowlist_enforces_strict_https_and_host_boundaries(): void
    {
        $validator = new HolySeeCatalogValidator;

        $this->assertTrue($validator->isAllowedOfficialUrl('https://www.vatican.va/content/vatican/en.html'));
        $this->assertTrue($validator->isAllowedOfficialUrl('https://press.vatican.va/content/salastampa/en/documentation/cardinali_biografie/cardinali_bio_parolin_p.html'));
        $this->assertTrue($validator->isAllowedOfficialUrl('https://www.doctrinafidei.va'));
        $this->assertTrue($validator->isAllowedOfficialUrl('https://www.nuntiususa.org'));

        $this->assertFalse($validator->isAllowedOfficialUrl('http://www.vatican.va'));
        $this->assertFalse($validator->isAllowedOfficialUrl('https://evil.example.com'));
        $this->assertFalse($validator->isAllowedOfficialUrl('https://vatican.va.evil.com'));
        $this->assertFalse($validator->isAllowedOfficialUrl('https://fake-nuntiususa.org'));
        $this->assertFalse($validator->isAllowedOfficialUrl(''));
    }

    public function test_validator_passes_real_committed_catalogs_and_fails_closed_on_bad_data(): void
    {
        $validator = new HolySeeCatalogValidator;

        $curia = json_decode((string) file_get_contents(database_path('seeders/data/holy_see_curia.json')), true);
        $cardinals = json_decode((string) file_get_contents(database_path('seeders/data/holy_see_cardinals.json')), true);

        $this->assertSame([], $validator->validateCuriaCatalog($curia, $curia));
        $this->assertSame([], $validator->validateCardinalsCatalog($cardinals, $cardinals));

        // Blank Supreme Pontiff leader_name must fail
        $badPope = $curia;
        $badPope['institutions'][0]['leader_name'] = '';
        $this->assertNotEmpty($validator->validateCuriaCatalog($badPope, $curia));

        // Dropping >10% of Curia institutions must fail
        $truncatedCuria = $curia;
        $truncatedCuria['institutions'] = array_slice($curia['institutions'], 0, 24);
        $this->assertNotEmpty($validator->validateCuriaCatalog($truncatedCuria, $curia));

        // Non-official URL must fail
        $unofficialCuria = $curia;
        $unofficialCuria['institutions'][3]['website'] = 'https://unofficial.example.org';
        $this->assertNotEmpty($validator->validateCuriaCatalog($unofficialCuria, $curia));

        // Invalid Cardinal order and >20% drop must fail
        $badCardinals = $cardinals;
        $badCardinals[0]['order'] = 'arch_cardinal';
        $this->assertNotEmpty($validator->validateCardinalsCatalog($badCardinals, $cardinals));

        $truncatedCardinals = array_slice($cardinals, 0, 9);
        $this->assertNotEmpty($validator->validateCardinalsCatalog($truncatedCardinals, $cardinals));
    }

    public function test_sync_detects_pope_nuncio_curia_and_cardinal_updates_without_deleting_on_failure(): void
    {
        $curia = json_decode((string) file_get_contents(database_path('seeders/data/holy_see_curia.json')), true);
        $cardinals = json_decode((string) file_get_contents(database_path('seeders/data/holy_see_cardinals.json')), true);

        $curiaPath = $this->tmpJsonPath($curia);
        $cardinalsPath = $this->tmpJsonPath($cardinals);

        try {
            Http::fake([
                'https://www.vatican.va/content/vatican/en.html' => Http::response(
                    '<html><head><title>Pope Francis II - The Holy See</title></head><body><h1>Pope Francis II</h1></body></html>',
                    200
                ),
                'https://www.nuntiususa.org' => Http::response(
                    '<html><body><p>Apostolic Nuncio to the United States: Cardinal Christophe Pierre</p></body></html>',
                    200
                ),
                'https://www.doctrinafidei.va' => Http::response(
                    '<html><body><p>Prefect: Cardinal Víctor Manuel Fernández</p></body></html>',
                    200
                ),
                'https://press.vatican.va/content/salastampa/en/documentation/cardinali_biografie/cardinali_bio_farrell_kj.html' => Http::response(
                    '<html><body><p>Cardinal-Priest, born on 2 September 1945</p></body></html>',
                    200
                ),
                'https://press.vatican.va/content/salastampa/en/documentation/cardinali_biografie/cardinali_bio_parolin_p.html' => Http::response(
                    '<html><body><p>Cardinal-Bishop, died on 10 January 2027</p></body></html>',
                    200
                ),
                '*' => Http::response('Temporarily unavailable', 500),
            ]);

            $service = app(HolySeeCatalogSyncService::class);

            // 1. Dry run detects changes & warnings without modifying files
            $dryResult = $service->sync(
                scope: 'all',
                write: false,
                curiaPath: $curiaPath,
                cardinalsPath: $cardinalsPath,
            );

            $this->assertFalse($dryResult['wrote_files']);
            $this->assertStringContainsString('CRITICAL: Supreme Pontiff change detected', $dryResult['report_markdown']);
            $this->assertStringContainsString('MANUAL REVIEW: Cardinal Pietro Parolin may be marked deceased', $dryResult['report_markdown']);
            $this->assertNotEmpty($dryResult['changes']);

            $unchangedCuria = json_decode((string) file_get_contents($curiaPath), true);
            $this->assertSame('Pope Leo XIV', $unchangedCuria['institutions'][0]['leader_name']);

            // 2. Write mode persists validated updates and never deletes cardinals
            $writeResult = $service->sync(
                scope: 'all',
                write: true,
                curiaPath: $curiaPath,
                cardinalsPath: $cardinalsPath,
            );

            $this->assertTrue($writeResult['wrote_files']);

            $updatedCuria = json_decode((string) file_get_contents($curiaPath), true);
            $bySlug = collect($updatedCuria['institutions'])->keyBy('slug');
            $this->assertSame('Pope Francis II', $bySlug['office_of_the_supreme_pontiff']['leader_name']);
            $this->assertSame('Cardinal Christophe Pierre', $bySlug['apostolic_nunciature_usa']['leader_name']);
            $this->assertSame('Cardinal Víctor Manuel Fernández', $bySlug['dicastery_doctrine_of_the_faith']['leader_name']);
            $this->assertNotNull($updatedCuria['last_verified_at']);

            $updatedCardinals = json_decode((string) file_get_contents($cardinalsPath), true);
            $this->assertCount(13, $updatedCardinals); // Parolin preserved despite deceased warning
            $byName = collect($updatedCardinals)->keyBy('name');
            $this->assertSame('cardinal_priest', $byName['Cardinal Kevin J. Farrell']['order']);
            $this->assertFalse($byName['Cardinal Kevin J. Farrell']['is_elector']);
        } finally {
            @unlink($curiaPath);
            @unlink($cardinalsPath);
        }
    }

    public function test_sync_refuses_unofficial_source_url(): void
    {
        config()->set('holy_see.sources.pope_url', 'https://evil.example.com/pope');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Blocked unofficial URL');

        app(HolySeeCatalogSyncService::class)->sync(scope: 'pope', write: false);
    }

    public function test_sync_workflow_opens_pr_and_prod_deploy_runs_holy_see_seeder(): void
    {
        $root = dirname(__DIR__, 3);
        $syncWorkflow = (string) file_get_contents($root.'/.github/workflows/sync-holy-see.yml');
        $prodWorkflow = (string) file_get_contents($root.'/.github/workflows/deploy-prod.yml');

        $this->assertStringContainsString("cron: '0 13 * * 1'", $syncWorkflow);
        $this->assertStringContainsString('holy-see:sync-catalog', $syncWorkflow);
        $this->assertStringContainsString('php artisan test --filter="HolySee"', $syncWorkflow);
        $this->assertStringContainsString('gh pr create', $syncWorkflow);
        $this->assertStringContainsString('chore/sync-holy-see-catalog', $syncWorkflow);
        $this->assertStringNotContainsString('git push origin main', $syncWorkflow);

        $this->assertStringContainsString('db:seed,--class=HolySeeSeeder,--force', $prodWorkflow);
    }
}
