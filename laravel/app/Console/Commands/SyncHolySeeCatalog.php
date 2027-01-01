<?php

namespace App\Console\Commands;

use App\Services\HolySee\HolySeeCatalogSyncService;
use Illuminate\Console\Command;
use RuntimeException;

class SyncHolySeeCatalog extends Command
{
    private const VALID_SCOPES = ['all', 'pope', 'nuncio', 'curia', 'cardinals'];

    protected $signature = 'holy-see:sync-catalog
                            {--only=all : Subset to check: all, pope, nuncio, curia, cardinals}
                            {--write : Write validated changes to the catalog JSON files (default is dry-run)}
                            {--touch-verified : Update last_verified_at even if no field values changed (requires --write)}
                            {--report= : Optional path to write a Markdown summary report for Pull Requests}';

    protected $description = 'Carefully check official Holy See / Nunciature sources for updates to the Pope, Apostolic Nuncio, Roman Curia, and Cardinals';

    public function handle(HolySeeCatalogSyncService $service): int
    {
        $scope = strtolower(trim((string) $this->option('only')));
        if (! in_array($scope, self::VALID_SCOPES, true)) {
            $this->error('Invalid --only option. Allowed: '.implode(', ', self::VALID_SCOPES));

            return self::FAILURE;
        }

        $write = (bool) $this->option('write');
        $touchVerified = (bool) $this->option('touch-verified');

        try {
            $result = $service->sync(
                scope: $scope,
                write: $write,
                touchVerified: $touchVerified,
            );
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $reportPath = $this->option('report');
        if (is_string($reportPath) && trim($reportPath) !== '') {
            file_put_contents(trim($reportPath), $result['report_markdown']);
            $this->line("Wrote Markdown report to {$reportPath}");
        }

        if ($result['warnings'] !== []) {
            $this->warn('Warnings ('.count($result['warnings']).'):');
            foreach ($result['warnings'] as $warning) {
                $this->warn('  - '.$warning);
            }
        }

        if ($result['changes'] !== []) {
            $this->table(
                ['Scope', 'Record', 'Field', 'Current', 'Proposed'],
                array_map(fn ($c) => [$c['scope'], $c['record'], $c['field'], $c['current'], $c['proposed']], $result['changes'])
            );
        } else {
            $this->info('No deterministic changes detected.');
        }

        $this->info(
            $write
                ? ($result['wrote_files'] ? 'Validated changes written to catalog JSON files.' : 'No catalog files required updates.')
                : 'Dry run complete — re-run with --write to save validated changes.'
        );

        return self::SUCCESS;
    }
}
