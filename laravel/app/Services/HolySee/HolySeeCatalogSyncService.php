<?php

namespace App\Services\HolySee;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

class HolySeeCatalogSyncService
{
    private const MONTH_PATTERN = 'January|February|March|April|May|June|July|August|September|October|November|December';

    public function __construct(
        private readonly HolySeeCatalogValidator $validator,
    ) {}

    /**
     * Deterministically check official Holy See / Nunciature sources for updates.
     *
     * @return array{
     *     scope: string,
     *     changes: array<int, array{scope: string, record: string, field: string, current: string, proposed: string, source: string}>,
     *     warnings: array<int, string>,
     *     wrote_files: bool,
     *     curia_updated: bool,
     *     cardinals_updated: bool,
     *     report_markdown: string
     * }
     */
    public function sync(
        string $scope = 'all',
        bool $write = false,
        bool $touchVerified = false,
        ?string $curiaPath = null,
        ?string $cardinalsPath = null,
    ): array {
        $curiaPath ??= database_path('seeders/data/holy_see_curia.json');
        $cardinalsPath ??= database_path('seeders/data/holy_see_cardinals.json');

        $originalCuria = $this->readJsonFile($curiaPath, 'Roman Curia catalog');
        $originalCardinals = $this->readJsonFile($cardinalsPath, 'Cardinals catalog');

        $curia = $originalCuria;
        $cardinals = $originalCardinals;
        $changes = [];
        $warnings = [];

        if (in_array($scope, ['all', 'pope'], true)) {
            $this->checkSupremePontiff($curia, $changes, $warnings);
        }

        if (in_array($scope, ['all', 'nuncio'], true)) {
            $this->checkApostolicNuncio($curia, $changes, $warnings);
        }

        if (in_array($scope, ['all', 'curia'], true)) {
            $this->checkCuriaInstitutions($curia, $changes, $warnings);
        }

        if (in_array($scope, ['all', 'cardinals'], true)) {
            $this->checkCardinals($cardinals, $changes, $warnings);
        }

        $validationErrors = array_merge(
            $this->validator->validateCuriaCatalog($curia, $originalCuria),
            $this->validator->validateCardinalsCatalog($cardinals, $originalCardinals),
        );

        if ($validationErrors !== []) {
            throw new RuntimeException(
                "Holy See catalog validation failed (nothing written):\n- ".implode("\n- ", $validationErrors)
            );
        }

        $curiaChanged = $curia !== $originalCuria;
        $cardinalsChanged = $cardinals !== $originalCardinals;
        $wroteFiles = false;

        if ($write && ($curiaChanged || $cardinalsChanged || $touchVerified)) {
            if ($curiaChanged || $touchVerified) {
                $curia['last_verified_at'] = now()->toDateString();
                $this->writeJsonAtomically($curiaPath, $curia);
                $wroteFiles = true;
            }

            if ($cardinalsChanged) {
                $this->writeJsonAtomically($cardinalsPath, $cardinals);
                $wroteFiles = true;
            }
        }

        $report = $this->buildMarkdownReport(
            scope: $scope,
            changes: $changes,
            warnings: $warnings,
            wroteFiles: $wroteFiles,
            dryRun: ! $write,
        );

        return [
            'scope' => $scope,
            'changes' => $changes,
            'warnings' => $warnings,
            'wrote_files' => $wroteFiles,
            'curia_updated' => $curiaChanged,
            'cardinals_updated' => $cardinalsChanged,
            'report_markdown' => $report,
        ];
    }

    /**
     * @param  array<string, mixed>  $curia
     * @param  array<int, array<string, string>>  $changes
     * @param  array<int, string>  $warnings
     */
    private function checkSupremePontiff(array &$curia, array &$changes, array &$warnings): void
    {
        $url = (string) config('holy_see.sources.pope_url', 'https://www.vatican.va/content/vatican/en.html');
        $html = $this->fetchOfficialPage($url, 'Supreme Pontiff', $warnings);
        if ($html === null) {
            return;
        }

        $candidates = [];
        if (preg_match('/<title[^>]*>(.*?)<\/title>/is', $html, $titleMatch)) {
            $candidates[] = $this->htmlToText($titleMatch[1]);
        }
        if (preg_match('/<h1[^>]*>(.*?)<\/h1>/is', $html, $h1Match)) {
            $candidates[] = $this->htmlToText($h1Match[1]);
        }
        $candidates[] = mb_substr($this->htmlToText($html), 0, 1500);

        $detected = null;
        foreach ($candidates as $text) {
            if (preg_match('/\bPope\s+([A-Z][a-z]+(?:\s+[A-Z][a-z]+)?(?:\s+(?:I|II|III|IV|V|VI|VII|VIII|IX|X|XI|XII|XIII|XIV|XV|XVI|XVII|XVIII|XIX|XX|XXI|XXII|XXIII|XXIV))?)\b/', $text, $match)) {
                $candidateName = $this->cleanPersonName('Pope '.$match[1]);
                if ($candidateName !== null && strlen($candidateName) >= 8) {
                    $detected = $candidateName;
                    break;
                }
            }
        }

        if ($detected === null) {
            $warnings[] = "Could not deterministically parse Supreme Pontiff name from {$url} — existing value preserved.";

            return;
        }

        foreach ($curia['institutions'] as &$institution) {
            if (($institution['slug'] ?? '') !== 'office_of_the_supreme_pontiff') {
                continue;
            }

            $current = trim((string) ($institution['leader_name'] ?? ''));
            if (mb_strtolower($current) !== mb_strtolower($detected)) {
                $institution['leader_name'] = $detected;
                $changes[] = [
                    'scope' => 'pope',
                    'record' => 'Office of the Supreme Pontiff',
                    'field' => 'leader_name',
                    'current' => $current !== '' ? $current : '(empty)',
                    'proposed' => $detected,
                    'source' => $url,
                ];
                $warnings[] = "CRITICAL: Supreme Pontiff change detected ({$current} -> {$detected}) — verify directly against vatican.va / press.vatican.va before merging!";
            }
        }
        unset($institution);
    }

    /**
     * @param  array<string, mixed>  $curia
     * @param  array<int, array<string, string>>  $changes
     * @param  array<int, string>  $warnings
     */
    private function checkApostolicNuncio(array &$curia, array &$changes, array &$warnings): void
    {
        $url = (string) config('holy_see.sources.nuncio_url', 'https://www.nuntiususa.org');
        $html = $this->fetchOfficialPage($url, 'Apostolic Nunciature to the United States', $warnings);
        if ($html === null) {
            return;
        }

        $text = $this->htmlToText($html);
        $detected = null;

        // Look near "Apostolic Nuncio" for a clearly titled bishop/cardinal name
        $patterns = [
            '/\b((?:His\s+Eminence\s+)?(?:Cardinal|Archbishop|Most\s+Rev\.?|His\s+Excellency(?:\s+Most\s+Rev\.?)?)\s+[A-Z][\p{L}\.\'\-]+(?:\s+[A-Z][\p{L}\.\'\-]+){1,4})\s*(?:,?\s+(?:is\s+the\s+|serves\s+as\s+)?(?:Apostolic\s+Nuncio|Nuncio\s+to\s+the\s+United\s+States))/u',
            '/Apostolic\s+Nuncio(?:\s+to\s+the\s+United\s+States)?\s*[:\-–—]?\s*((?:Cardinal|Archbishop|Most\s+Rev\.?|His\s+Excellency(?:\s+Most\s+Rev\.?)?)\s+[A-Z][\p{L}\.\'\-]+(?:\s+[A-Z][\p{L}\.\'\-]+){1,4})/u',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text, $match)) {
                $detected = $this->normalizeNuncioName($match[1]);
                if ($detected !== null) {
                    break;
                }
            }
        }

        if ($detected === null) {
            $warnings[] = "Could not deterministically parse Apostolic Nuncio name from {$url} — existing value preserved.";

            return;
        }

        foreach ($curia['institutions'] as &$institution) {
            if (($institution['slug'] ?? '') !== 'apostolic_nunciature_usa') {
                continue;
            }

            $current = trim((string) ($institution['leader_name'] ?? ''));
            if (mb_strtolower($current) !== mb_strtolower($detected)) {
                $institution['leader_name'] = $detected;
                $changes[] = [
                    'scope' => 'nuncio',
                    'record' => 'Apostolic Nunciature to the United States',
                    'field' => 'leader_name',
                    'current' => $current !== '' ? $current : '(empty)',
                    'proposed' => $detected,
                    'source' => $url,
                ];
            }
        }
        unset($institution);
    }

    /**
     * @param  array<string, mixed>  $curia
     * @param  array<int, array<string, string>>  $changes
     * @param  array<int, string>  $warnings
     */
    private function checkCuriaInstitutions(array &$curia, array &$changes, array &$warnings): void
    {
        $titlePattern = '(?:Cardinal|Archbishop|Bishop|Most\s+Rev\.?|Rev\.?|Monsignor|Msgr\.?|Sr\.?|Sister|Dr\.?)';

        foreach ($curia['institutions'] as &$institution) {
            $slug = (string) ($institution['slug'] ?? '');
            if (in_array($slug, ['office_of_the_supreme_pontiff', 'apostolic_nunciature_usa'], true)) {
                continue;
            }

            $url = trim((string) ($institution['website'] ?? ''));
            if ($url === '') {
                continue;
            }

            $html = $this->fetchOfficialPage($url, (string) ($institution['name'] ?? $slug), $warnings);
            if ($html === null) {
                continue;
            }

            $leaderTitle = trim((string) ($institution['leader_title'] ?? ''));
            if ($leaderTitle === '') {
                continue;
            }

            $text = $this->htmlToText($html);
            $escapedTitle = preg_quote($leaderTitle, '/');

            $detected = null;
            $patterns = [
                "/\b{$escapedTitle}\s*[:\-–—]\s*({$titlePattern}\s+[A-Z][\\p{L}\\.'\\-]+(?:\\s+[A-Z][\\p{L}\\.'\\-]+){1,4})/u",
                "/\b({$titlePattern}\s+[A-Z][\\p{L}\\.'\\-]+(?:\\s+[A-Z][\\p{L}\\.'\\-]+){1,4})\s*[,—–\-]\s*{$escapedTitle}\b/u",
            ];

            foreach ($patterns as $pattern) {
                if (preg_match($pattern, $text, $match)) {
                    $detected = $this->cleanPersonName($match[1]);
                    if ($detected !== null) {
                        break;
                    }
                }
            }

            if ($detected === null) {
                continue;
            }

            $current = trim((string) ($institution['leader_name'] ?? ''));
            if (mb_strtolower($current) !== mb_strtolower($detected)) {
                $institution['leader_name'] = $detected;
                $changes[] = [
                    'scope' => 'curia',
                    'record' => (string) ($institution['name'] ?? $slug),
                    'field' => 'leader_name',
                    'current' => $current !== '' ? $current : '(empty)',
                    'proposed' => $detected,
                    'source' => $url,
                ];
            }
        }
        unset($institution);
    }

    /**
     * @param  array<int, array<string, mixed>>  $cardinals
     * @param  array<int, array<string, string>>  $changes
     * @param  array<int, string>  $warnings
     */
    private function checkCardinals(array &$cardinals, array &$changes, array &$warnings): void
    {
        $today = CarbonImmutable::today();

        foreach ($cardinals as &$cardinal) {
            $name = (string) ($cardinal['name'] ?? 'Cardinal');
            $url = trim((string) ($cardinal['vatican_url'] ?? ''));
            if ($url === '') {
                continue;
            }

            $html = $this->fetchOfficialPage($url, $name, $warnings);
            if ($html === null) {
                continue;
            }

            $text = $this->htmlToText($html);
            $headerSnippet = mb_substr($text, 0, 1800);

            // 1. Flag possible deceased notice for human review (NEVER auto-delete)
            if (preg_match('/\b(?:died\s+on|passed\s+away|deceased)\b/i', $headerSnippet)) {
                $warnings[] = "MANUAL REVIEW: {$name} may be marked deceased on {$url} — verify and archive manually if confirmed.";
            }

            // 2. Canonical Order (Cardinal-Bishop / Cardinal-Priest / Cardinal-Deacon)
            $detectedOrder = $this->detectCardinalOrder($text);
            if ($detectedOrder !== null && ($cardinal['order'] ?? '') !== $detectedOrder) {
                $changes[] = [
                    'scope' => 'cardinals',
                    'record' => $name,
                    'field' => 'order',
                    'current' => (string) ($cardinal['order'] ?? '(empty)'),
                    'proposed' => $detectedOrder,
                    'source' => $url,
                ];
                $cardinal['order'] = $detectedOrder;
            }

            // 3. Conclave Elector status (over age 80 -> non-elector)
            $isOver80 = false;
            $explicitNonElector = (bool) preg_match('/\bnon[- ]elector\b/i', $headerSnippet);
            $birthDate = $this->parseBirthDate($text);

            if ($birthDate !== null && $birthDate->age >= 80) {
                $isOver80 = true;
            }

            if (($isOver80 || $explicitNonElector) && ($cardinal['is_elector'] ?? false) === true) {
                $cardinal['is_elector'] = false;
                $changes[] = [
                    'scope' => 'cardinals',
                    'record' => $name,
                    'field' => 'is_elector',
                    'current' => 'true',
                    'proposed' => 'false'.($birthDate ? " (age {$birthDate->diffInYears($today)})" : ''),
                    'source' => $url,
                ];
            }
        }
        unset($cardinal);
    }

    private function detectCardinalOrder(string $text): ?string
    {
        if (preg_match('/\b(?:Cardinal[- ]Bishop|Order\s+of\s+Bishops)\b/i', $text)) {
            return 'cardinal_bishop';
        }
        if (preg_match('/\b(?:Cardinal[- ]Priest|Order\s+of\s+Priests)\b/i', $text)) {
            return 'cardinal_priest';
        }
        if (preg_match('/\b(?:Cardinal[- ]Deacon|Order\s+of\s+Deacons)\b/i', $text)) {
            return 'cardinal_deacon';
        }

        return null;
    }

    private function parseBirthDate(string $text): ?CarbonImmutable
    {
        // "born on 29 June 1946" or "born 29 June 1946"
        if (preg_match('/\bborn(?:\s+on)?\s+(\d{1,2})\s+('.self::MONTH_PATTERN.')\s+(\d{4})\b/i', $text, $m)) {
            try {
                return CarbonImmutable::parse("{$m[1]} {$m[2]} {$m[3]}");
            } catch (Throwable) {
                return null;
            }
        }

        // "born June 29, 1946" or "born on June 29, 1946"
        if (preg_match('/\bborn(?:\s+on)?\s+('.self::MONTH_PATTERN.')\s+(\d{1,2}),?\s+(\d{4})\b/i', $text, $m)) {
            try {
                return CarbonImmutable::parse("{$m[1]} {$m[2]}, {$m[3]}");
            } catch (Throwable) {
                return null;
            }
        }

        return null;
    }

    private function normalizeNuncioName(string $raw): ?string
    {
        $cleaned = preg_replace('/^His\s+Eminence\s+/i', '', trim($raw)) ?? $raw;
        $cleaned = preg_replace('/^His\s+Excellency\s+(?:Most\s+Rev\.?\s+)?/i', 'Most Rev. ', $cleaned) ?? $cleaned;
        $cleaned = preg_replace('/^Archbishop\s+/i', 'Most Rev. ', $cleaned) ?? $cleaned;

        return $this->cleanPersonName($cleaned);
    }

    private function cleanPersonName(string $raw): ?string
    {
        $cleaned = trim((string) preg_replace('/\s+/', ' ', $raw));
        $cleaned = rtrim($cleaned, '.,;:-–—');

        if ($cleaned === '' || strlen($cleaned) > 80) {
            return null;
        }

        return $cleaned;
    }

    /**
     * @param  array<int, string>  $warnings
     */
    private function fetchOfficialPage(string $url, string $label, array &$warnings): ?string
    {
        if (! $this->validator->isAllowedOfficialUrl($url)) {
            throw new RuntimeException("Blocked unofficial URL '{$url}' for {$label}. Only official HTTPS .va and nuntiususa.org domains are allowed.");
        }

        try {
            $response = Http::timeout((int) config('holy_see.http_timeout', 20))
                ->withUserAgent((string) config('holy_see.user_agent', 'DRM-Catholic-Catalog-Sync/1.0'))
                ->get($url);

            if (! $response->successful()) {
                $warnings[] = "Unreachable official page ({$response->status()}) for {$label}: {$url} — existing value preserved.";

                return null;
            }

            return $response->body();
        } catch (Throwable $e) {
            $warnings[] = "Request failed for {$label} ({$url}): {$e->getMessage()} — existing value preserved.";

            return null;
        }
    }

    private function htmlToText(string $html): string
    {
        $stripped = preg_replace('/<(script|style|noscript)\b[^>]*>.*?<\/\1>/is', ' ', $html) ?? $html;
        $text = strip_tags($stripped);

        return trim((string) preg_replace('/\s+/', ' ', html_entity_decode($text, ENT_QUOTES | ENT_HTML5)));
    }

    /**
     * @return array<mixed>
     */
    private function readJsonFile(string $path, string $label): array
    {
        if (! file_exists($path)) {
            throw new RuntimeException("{$label} file not found at {$path}.");
        }

        $decoded = json_decode((string) file_get_contents($path), true);
        if (! is_array($decoded)) {
            throw new RuntimeException("Invalid JSON in {$label} at {$path}.");
        }

        return $decoded;
    }

    /**
     * @param  array<mixed>  $data
     */
    private function writeJsonAtomically(string $path, array $data): void
    {
        $encoded = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($encoded === false) {
            throw new RuntimeException("Failed to encode JSON for {$path}.");
        }

        $dir = dirname($path);
        $tmpPath = tempnam($dir, 'holy_see_');
        if ($tmpPath === false) {
            throw new RuntimeException("Unable to create temporary file in {$dir}.");
        }

        try {
            if (file_put_contents($tmpPath, $encoded."\n") === false) {
                throw new RuntimeException("Failed to write temporary JSON file {$tmpPath}.");
            }
            if (! rename($tmpPath, $path)) {
                throw new RuntimeException("Failed to atomically replace {$path}.");
            }
        } catch (Throwable $e) {
            @unlink($tmpPath);
            throw $e;
        }
    }

    /**
     * @param  array<int, array<string, string>>  $changes
     * @param  array<int, string>  $warnings
     */
    private function buildMarkdownReport(
        string $scope,
        array $changes,
        array $warnings,
        bool $wroteFiles,
        bool $dryRun,
    ): string {
        $lines = [
            '## Holy See, Roman Curia & Cardinals Catalog Sync Report',
            '',
            '- **Checked at:** '.now()->toIso8601String(),
            '- **Scope:** `'.$scope.'`',
            '- **Mode:** '.($dryRun ? 'Dry run (no files modified)' : ($wroteFiles ? 'Updated catalog files' : 'No file changes written')),
            '- **Proposed changes:** '.count($changes),
            '- **Warnings / manual checks:** '.count($warnings),
            '',
        ];

        if ($warnings !== []) {
            $lines[] = '### Warnings & Manual Review Items';
            $lines[] = '';
            foreach ($warnings as $warning) {
                $lines[] = '- '.$warning;
            }
            $lines[] = '';
        }

        if ($changes !== []) {
            $lines[] = '### Proposed Field Changes';
            $lines[] = '';
            $lines[] = '| Scope | Record | Field | Current | Proposed | Source |';
            $lines[] = '| --- | --- | --- | --- | --- | --- |';
            foreach ($changes as $change) {
                $lines[] = sprintf(
                    '| `%s` | %s | `%s` | %s | %s | %s |',
                    $change['scope'],
                    str_replace('|', '\\|', $change['record']),
                    $change['field'],
                    str_replace('|', '\\|', $change['current']),
                    str_replace('|', '\\|', $change['proposed']),
                    $change['source'],
                );
            }
            $lines[] = '';
        } else {
            $lines[] = 'No deterministic field changes were detected from official sources.';
            $lines[] = '';
        }

        $lines[] = '### Human Review Checklist (Before Merging)';
        $lines[] = '';
        $lines[] = '- [ ] Confirm any **Supreme Pontiff** or **Apostolic Nuncio** change directly on `vatican.va` / `nuntiususa.org`.';
        $lines[] = '- [ ] Verify **Roman Curia** prefect/head names against official Dicastery pages.';
        $lines[] = '- [ ] Verify **Cardinal** canonical orders (CIC c. 350 §1) and conclave elector/over-80 status (and check any deceased warnings).';
        $lines[] = '- [ ] Confirm CI checks (`HolySeeTest`) pass — merging to `main` automatically runs `HolySeeSeeder` in production.';

        return implode("\n", $lines)."\n";
    }
}
