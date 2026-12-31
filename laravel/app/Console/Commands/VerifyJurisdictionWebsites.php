<?php

namespace App\Console\Commands;

use App\Models\Jurisdiction;
use App\Services\WebsiteVerificationService;
use Illuminate\Console\Command;

class VerifyJurisdictionWebsites extends Command
{
    protected $signature = 'drm:verify-websites {--jurisdiction= : Optional jurisdiction UUID or name fragment} {--limit=5 : Max jurisdictions to scan}';

    protected $description = 'Scan diocese/archdiocese websites with the configured AI extractor and queue verification flags for any mismatches';

    public function handle(WebsiteVerificationService $service): int
    {
        $query = Jurisdiction::query()->whereNotNull('website')->where('website', '!=', '');

        if ($filter = $this->option('jurisdiction')) {
            $query->where(function ($q) use ($filter) {
                $q->where('id', $filter)
                    ->orWhereRaw('LOWER(name) LIKE ?', ['%'.mb_strtolower((string) $filter).'%']);
            });
        }

        $jurisdictions = $query->orderBy('name')->limit((int) $this->option('limit'))->get();

        if ($jurisdictions->isEmpty()) {
            $this->warn('No jurisdictions with a website URL matched your criteria.');

            return self::SUCCESS;
        }

        $totalFlags = 0;

        foreach ($jurisdictions as $jurisdiction) {
            $this->line("Scanning {$jurisdiction->name} ({$jurisdiction->website})...");
            $result = $service->scanJurisdiction($jurisdiction);

            if ($result['skipped']) {
                $this->line('  Skipped (unchanged or unreachable).');

                continue;
            }

            $totalFlags += $result['flags_created'];
            $this->info("  Queued {$result['flags_created']} verification flag(s).");
        }

        $this->info("Done. Total flags queued: {$totalFlags}");

        return self::SUCCESS;
    }
}
