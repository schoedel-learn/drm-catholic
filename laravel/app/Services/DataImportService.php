<?php

namespace App\Services;

use App\Models\Clergy;
use App\Models\Contact;
use App\Models\EntityType;
use App\Models\ImportBatch;
use App\Models\ImportRow;
use App\Models\Organization;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class DataImportService
{
    private const FIELD_ALIASES = [
        'first_name' => ['first_name', 'first name', 'firstname', 'given name', 'fname'],
        'last_name' => ['last_name', 'last name', 'lastname', 'surname', 'family name', 'lname'],
        'full_name' => ['name', 'full name', 'full_name', 'priest name', 'clergy name', 'contact name', 'person'],
        'title' => ['title', 'prefix', 'salutation', 'honorific'],
        'role' => ['role', 'position', 'job title', 'office', 'ministry'],
        'email' => ['email', 'email address', 'e-mail', 'primary email', 'office email', 'mail'],
        'secondary_email' => ['secondary email', 'secondary_email', 'alt email', 'personal email'],
        'phone' => ['phone', 'phone number', 'telephone', 'primary phone', 'office phone', 'tel', 'cell', 'mobile'],
        'secondary_phone' => ['secondary phone', 'secondary_phone', 'alt phone', 'fax'],
        'organization_name' => ['organization', 'organization_name', 'parish', 'parish name', 'school', 'assignment', 'assigned to', 'church'],
        'name' => ['name', 'organization', 'organization name', 'parish', 'parish name', 'school name', 'church name', 'entity'],
        'entity_type_name' => ['type', 'entity type', 'entity_type', 'category', 'org type'],
        'website' => ['website', 'url', 'web', 'site', 'homepage'],
        'street' => ['street', 'address', 'street address', 'address 1', 'line 1'],
        'city' => ['city', 'town', 'municipality'],
        'state' => ['state', 'st', 'province'],
        'zip' => ['zip', 'zipcode', 'zip code', 'postal', 'postal code'],
        'ordination_type' => ['ordination_type', 'order', 'ordination type', 'rank', 'vocation'],
        'ordination_date' => ['ordination_date', 'ordination date', 'ordained'],
        'status' => ['status', 'active status', 'state'],
        'notes' => ['notes', 'note', 'comments', 'comment', 'bio'],
    ];

    /**
     * Stage a CSV or Excel (.xlsx) file upload into an ImportBatch with mapping and duplicate checks.
     */
    public function stageCsvUpload(UploadedFile $file, string $entityType, int $userId, ?string $jurisdictionId, bool $useAiHeaderMapping = false): ImportBatch
    {
        $ext = strtolower($file->getClientOriginalExtension());
        $isXlsx = $ext === 'xlsx';

        [$headers, $rows] = $isXlsx
            ? $this->parseXlsx($file->getRealPath())
            : $this->parseCsv((string) file_get_contents($file->getRealPath()));

        if (empty($headers) || empty($rows)) {
            throw new RuntimeException(
                $isXlsx
                    ? 'No header or data rows were found in the first sheet of the Excel file.'
                    : 'No header or data rows were found in the spreadsheet file.'
            );
        }

        $aiUsed = false;
        $mapping = $this->mapHeadersWithHeuristic($headers, $entityType);

        if ($useAiHeaderMapping && $this->hasGeminiKey()) {
            $aiMapping = $this->mapHeadersWithGemini($headers, $entityType);
            if (! empty($aiMapping)) {
                $mapping = array_merge($mapping, $aiMapping);
                $aiUsed = true;
            }
        }

        $batch = ImportBatch::create([
            'jurisdiction_id' => $jurisdictionId,
            'created_by' => $userId,
            'entity_type' => $entityType,
            'source_type' => $isXlsx ? 'xlsx' : 'csv',
            'filename' => $file->getClientOriginalName(),
            'status' => ImportBatch::STATUS_REVIEW,
            'ai_used' => $aiUsed,
            'column_mapping' => $mapping,
        ]);

        $this->stagePreparedRows($batch, $rows, $mapping, $entityType, $jurisdictionId);

        return $batch;
    }

    /**
     * Stage pasted directory text or plain-text extracted from a directory using Gemini AI (or simple line fallback).
     */
    public function stageTextImport(string $text, string $entityType, int $userId, ?string $jurisdictionId, string $sourceType = 'paste', ?string $filename = null, bool $allowAi = false): ImportBatch
    {
        if (! $allowAi) {
            throw new RuntimeException(
                'Optional AI assistance is turned off for your diocese. Upload a spreadsheet (.xlsx or .csv) for 100% local import, or ask a diocese administrator to enable optional AI in Team Settings.'
            );
        }

        if (! $this->hasGeminiKey()) {
            throw new RuntimeException(
                'AI text extraction is not configured on this server. Upload a spreadsheet (.xlsx or .csv) for 100% local import instead.'
            );
        }

        $extracted = $this->extractRowsWithGemini($text, $entityType);
        $aiUsed = ! empty($extracted);

        if (empty($extracted)) {
            throw new RuntimeException('Could not extract structured records from the provided text.');
        }

        $batch = ImportBatch::create([
            'jurisdiction_id' => $jurisdictionId,
            'created_by' => $userId,
            'entity_type' => $entityType,
            'source_type' => $sourceType,
            'filename' => $filename,
            'status' => ImportBatch::STATUS_REVIEW,
            'ai_used' => $aiUsed,
            'column_mapping' => null,
        ]);

        $this->stagePreparedRows($batch, $extracted, null, $entityType, $jurisdictionId);

        return $batch;
    }

    /**
     * Evaluate rows in O(1) against a preloaded duplicate lookup and chunk-insert ImportRows.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @param  array<string, string>|null  $mapping
     */
    private function stagePreparedRows(ImportBatch $batch, array $rows, ?array $mapping, string $entityType, ?string $jurisdictionId): void
    {
        $lookup = $this->preloadDuplicateLookup($entityType);
        $now = now()->toDateTimeString();
        $insertRows = [];

        foreach ($rows as $index => $rawRow) {
            $mapped = $mapping !== null
                ? $this->applyMapping($rawRow, $mapping, $entityType)
                : $rawRow;

            [$status, $duplicateId, $issues] = $this->evaluateRowWithLookup($mapped, $entityType, $lookup);

            $insertRows[] = [
                'jurisdiction_id' => $jurisdictionId,
                'import_batch_id' => $batch->id,
                'row_number' => $index + 1,
                'raw_data' => json_encode($rawRow),
                'mapped_data' => json_encode($mapped),
                'status' => $status,
                'duplicate_match_id' => $duplicateId,
                'issues' => ! empty($issues) ? json_encode($issues) : null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        DB::transaction(function () use ($insertRows, $batch) {
            foreach (array_chunk($insertRows, 200) as $chunk) {
                ImportRow::insert($chunk);
            }

            $batch->refreshCounts();
        });
    }

    /**
     * Preload existing tenant keys once to eliminate O(N) duplicate queries during import staging.
     *
     * @return array<string, array<string, array{id: string, label: string}>>
     */
    private function preloadDuplicateLookup(string $entityType): array
    {
        if ($entityType === ImportBatch::ENTITY_ORGANIZATION) {
            $byName = [];
            foreach (Organization::query()->get(['id', 'name']) as $org) {
                $byName[mb_strtolower(trim($org->name))] = [
                    'id' => (string) $org->id,
                    'label' => $org->name,
                ];
            }

            return ['org_name' => $byName];
        }

        $byEmail = [];
        $byName = [];
        foreach (Contact::query()->get(['id', 'first_name', 'last_name', 'email']) as $contact) {
            $email = trim((string) ($contact->email ?? ''));
            if ($email !== '') {
                $byEmail[mb_strtolower($email)] = [
                    'id' => (string) $contact->id,
                    'label' => $email,
                ];
            }

            $first = trim((string) ($contact->first_name ?? ''));
            $last = trim((string) ($contact->last_name ?? ''));
            if ($first !== '' && $last !== '') {
                $byName[mb_strtolower($first).'|'.mb_strtolower($last)] = [
                    'id' => (string) $contact->id,
                    'label' => "{$first} {$last}",
                ];
            }
        }

        return ['email' => $byEmail, 'name' => $byName];
    }

    /**
     * @return array{0: string, 1: ?string, 2: array<int, string>}
     */
    private function evaluateRowWithLookup(array $mapped, string $entityType, array $lookup): array
    {
        if ($entityType === ImportBatch::ENTITY_ORGANIZATION) {
            $name = trim((string) ($mapped['name'] ?? ''));
            if ($name === '') {
                return [ImportRow::STATUS_NEEDS_REVIEW, null, ['Missing organization name']];
            }

            $match = $lookup['org_name'][mb_strtolower($name)] ?? null;
            if ($match) {
                return [ImportRow::STATUS_DUPLICATE, $match['id'], ["Matches existing organization: {$match['label']}"]];
            }

            return [ImportRow::STATUS_READY, null, []];
        }

        $first = trim((string) ($mapped['first_name'] ?? ''));
        $last = trim((string) ($mapped['last_name'] ?? ''));
        $email = trim((string) ($mapped['email'] ?? ''));

        if ($first === '' && $last === '') {
            return [ImportRow::STATUS_NEEDS_REVIEW, null, ['Missing first and last name']];
        }

        if ($email !== '') {
            $match = $lookup['email'][mb_strtolower($email)] ?? null;
            if ($match) {
                return [ImportRow::STATUS_DUPLICATE, $match['id'], ["Matches existing email: {$match['label']}"]];
            }
        }

        if ($first !== '' && $last !== '') {
            $match = $lookup['name'][mb_strtolower($first).'|'.mb_strtolower($last)] ?? null;
            if ($match) {
                return [ImportRow::STATUS_DUPLICATE, $match['id'], ["Matches existing contact: {$match['label']}"]];
            }
        }

        return [ImportRow::STATUS_READY, null, []];
    }

    /**
     * Commit all `ready` rows inside a batch transactionally into live tenant tables.
     */
    public function commitBatch(ImportBatch $batch, ?string $jurisdictionId): int
    {
        $imported = 0;

        DB::transaction(function () use ($batch, $jurisdictionId, &$imported) {
            $rows = $batch->rows()->where('status', ImportRow::STATUS_READY)->get();

            $defaultOrgTypeId = null;
            if ($batch->entity_type === ImportBatch::ENTITY_ORGANIZATION) {
                $defaultOrgTypeId = EntityType::query()
                    ->where('jurisdiction_id', $jurisdictionId)
                    ->where('base_entity', EntityType::BASE_ORGANIZATION)
                    ->orderByRaw("CASE WHEN slug = 'parish' THEN 0 ELSE 1 END")
                    ->value('id');
            }

            foreach ($rows as $row) {
                $data = $row->mapped_data ?? [];
                $createdId = match ($batch->entity_type) {
                    ImportBatch::ENTITY_ORGANIZATION => $this->commitOrganization($data, $jurisdictionId, $defaultOrgTypeId),
                    ImportBatch::ENTITY_CLERGY => $this->commitClergy($data, $jurisdictionId),
                    default => $this->commitContact($data, $jurisdictionId),
                };

                if ($createdId) {
                    $row->forceFill([
                        'status' => ImportRow::STATUS_IMPORTED,
                        'created_record_id' => $createdId,
                    ])->save();
                    $imported++;
                }
            }

            $batch->forceFill(['status' => ImportBatch::STATUS_COMMITTED])->save();
            $batch->refreshCounts();
        });

        return $imported;
    }

    /**
     * Evaluate a single mapped row for required fields & duplicates inside the current tenant.
     *
     * @return array{0: string, 1: ?string, 2: array<int, string>}
     */
    public function evaluateRow(array $mapped, string $entityType, ?string $jurisdictionId): array
    {
        $issues = [];
        $duplicateId = null;

        if ($entityType === ImportBatch::ENTITY_ORGANIZATION) {
            $name = trim((string) ($mapped['name'] ?? ''));
            if ($name === '') {
                return [ImportRow::STATUS_NEEDS_REVIEW, null, ['Missing organization name']];
            }

            $existing = Organization::query()
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
                ->first();

            if ($existing) {
                return [ImportRow::STATUS_DUPLICATE, (string) $existing->id, ["Matches existing organization: {$existing->name}"]];
            }

            return [ImportRow::STATUS_READY, null, $issues];
        }

        // Contact or Clergy
        $first = trim((string) ($mapped['first_name'] ?? ''));
        $last = trim((string) ($mapped['last_name'] ?? ''));
        $email = trim((string) ($mapped['email'] ?? ''));

        if ($first === '' && $last === '') {
            return [ImportRow::STATUS_NEEDS_REVIEW, null, ['Missing first and last name']];
        }

        if ($email !== '') {
            $existing = Contact::query()
                ->whereRaw('LOWER(email) = ?', [mb_strtolower($email)])
                ->first();
            if ($existing) {
                return [ImportRow::STATUS_DUPLICATE, (string) $existing->id, ["Matches existing email: {$existing->email}"]];
            }
        }

        if ($first !== '' && $last !== '') {
            $existing = Contact::query()
                ->whereRaw('LOWER(first_name) = ?', [mb_strtolower($first)])
                ->whereRaw('LOWER(last_name) = ?', [mb_strtolower($last)])
                ->first();
            if ($existing) {
                return [ImportRow::STATUS_DUPLICATE, (string) $existing->id, ["Matches existing contact: {$existing->first_name} {$existing->last_name}"]];
            }
        }

        return [ImportRow::STATUS_READY, $duplicateId, $issues];
    }

    /**
     * Parse the first worksheet of an Excel .xlsx file using ZipArchive + SimpleXML.
     *
     * @return array{0: array<int, string>, 1: array<int, array<string, string>>}
     */
    private function parseXlsx(string $filePath): array
    {
        $zip = new \ZipArchive;
        if ($zip->open($filePath) !== true) {
            throw new RuntimeException('Could not open the Excel (.xlsx) file. Make sure it is a valid .xlsx workbook.');
        }

        // Load shared strings table if present
        $sharedStrings = [];
        $sharedXml = $zip->getFromName('xl/sharedStrings.xml');
        if ($sharedXml !== false) {
            $sx = @simplexml_load_string($sharedXml);
            if ($sx !== false) {
                foreach ($sx->si as $si) {
                    if (isset($si->t)) {
                        $sharedStrings[] = (string) $si->t;
                    } elseif (isset($si->r)) {
                        $parts = [];
                        foreach ($si->r as $run) {
                            $parts[] = (string) $run->t;
                        }
                        $sharedStrings[] = implode('', $parts);
                    } else {
                        $sharedStrings[] = '';
                    }
                }
            }
        }

        // Parse date cell style indexes from xl/styles.xml so Excel serial numbers convert to YYYY-MM-DD
        $dateStyleIndexes = $this->extractXlsxDateStyles($zip->getFromName('xl/styles.xml'));

        // Resolve the actual first worksheet path from workbook.xml + workbook.xml.rels
        $firstSheetPath = $this->resolveFirstXlsxSheetPath($zip);
        $sheetXml = $zip->getFromName($firstSheetPath);
        if ($sheetXml === false && $firstSheetPath !== 'xl/worksheets/sheet1.xml') {
            $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        }
        $zip->close();

        if ($sheetXml === false) {
            throw new RuntimeException('Could not find the first worksheet inside the Excel file.');
        }

        $xml = @simplexml_load_string($sheetXml);
        if ($xml === false || ! isset($xml->sheetData->row)) {
            return [[], []];
        }

        $grid = [];
        foreach ($xml->sheetData->row as $rowNode) {
            $rowCells = [];
            foreach ($rowNode->c as $cell) {
                $ref = (string) $cell['r'];
                $colIndex = $this->xlsxColToIndex($ref);
                $type = (string) $cell['t'];
                $styleAttr = isset($cell['s']) ? (int) $cell['s'] : null;

                if ($type === 's') {
                    $idx = (int) ($cell->v ?? 0);
                    $val = $sharedStrings[$idx] ?? '';
                } elseif ($type === 'inlineStr') {
                    $val = (string) ($cell->is->t ?? '');
                } else {
                    $val = (string) ($cell->v ?? '');
                    if (
                        $val !== ''
                        && $type !== 'b'
                        && $styleAttr !== null
                        && isset($dateStyleIndexes[$styleAttr])
                        && is_numeric($val)
                    ) {
                        $serial = (float) $val;
                        if ($serial > 1 && $serial < 100000) {
                            $val = Carbon::create(1899, 12, 30, 0, 0, 0, 'UTC')
                                ->addDays((int) floor($serial))
                                ->toDateString();
                        }
                    }
                }

                $rowCells[$colIndex] = trim($val);
            }

            if (! empty($rowCells)) {
                $grid[] = $rowCells;
            }
            if (count($grid) > 501) {
                break;
            }
        }

        if (empty($grid)) {
            return [[], []];
        }

        $headerRow = array_shift($grid);
        ksort($headerRow);
        $maxCol = empty($headerRow) ? 0 : max(array_keys($headerRow));

        $headers = [];
        for ($i = 0; $i <= $maxCol; $i++) {
            $headers[$i] = trim((string) ($headerRow[$i] ?? ''));
        }

        $rows = [];
        foreach ($grid as $rowCells) {
            if (count(array_filter($rowCells, fn ($v) => $v !== '')) === 0) {
                continue;
            }
            $row = [];
            foreach ($headers as $i => $header) {
                if ($header !== '') {
                    $row[$header] = $rowCells[$i] ?? '';
                }
            }
            $rows[] = $row;
        }

        return [array_values($headers), $rows];
    }

    private function resolveFirstXlsxSheetPath(\ZipArchive $zip): string
    {
        $workbookXml = $zip->getFromName('xl/workbook.xml');
        $relsXml = $zip->getFromName('xl/_rels/workbook.xml.rels');

        if ($workbookXml === false || $relsXml === false) {
            return 'xl/worksheets/sheet1.xml';
        }

        $wb = @simplexml_load_string($workbookXml);
        $rels = @simplexml_load_string($relsXml);

        if ($wb === false || $rels === false) {
            return 'xl/worksheets/sheet1.xml';
        }

        $wb->registerXPathNamespace('s', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $sheets = $wb->xpath('//s:sheets/s:sheet') ?: $wb->xpath('//*[local-name()="sheet"]');
        if (empty($sheets)) {
            return 'xl/worksheets/sheet1.xml';
        }

        $firstSheet = $sheets[0];
        $rAttrs = $firstSheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships');
        $relId = (string) ($rAttrs['id'] ?? $firstSheet['id'] ?? '');
        if ($relId === '') {
            return 'xl/worksheets/sheet1.xml';
        }

        $relNodes = $rels->xpath('//*[local-name()="Relationship"]') ?: [];
        foreach ($relNodes as $rel) {
            if ((string) $rel['Id'] === $relId) {
                $target = ltrim(str_replace('\\', '/', (string) $rel['Target']), '/');
                if ($target === '') {
                    break;
                }

                return str_starts_with($target, 'xl/') ? $target : 'xl/'.$target;
            }
        }

        return 'xl/worksheets/sheet1.xml';
    }

    /**
     * Identify cellXfs style indexes that format values as dates.
     *
     * @return array<int, bool>
     */
    private function extractXlsxDateStyles(string|false $stylesXml): array
    {
        if ($stylesXml === false) {
            return [];
        }

        $sx = @simplexml_load_string($stylesXml);
        if ($sx === false) {
            return [];
        }

        $customFormats = [];
        foreach ($sx->xpath('//*[local-name()="numFmts"]/*[local-name()="numFmt"]') ?: [] as $fmt) {
            $id = (int) $fmt['numFmtId'];
            $customFormats[$id] = (string) $fmt['formatCode'];
        }

        $builtInDateIds = array_flip([14, 15, 16, 17, 18, 19, 20, 21, 22, 45, 46, 47]);
        $dateStyles = [];
        $xfs = $sx->xpath('//*[local-name()="cellXfs"]/*[local-name()="xf"]') ?: [];

        foreach ($xfs as $idx => $xf) {
            $numFmtId = (int) $xf['numFmtId'];
            if (isset($builtInDateIds[$numFmtId])) {
                $dateStyles[$idx] = true;

                continue;
            }

            if (isset($customFormats[$numFmtId])) {
                $code = preg_replace('/"[^"]*"|\[[^\]]*\]|\\\\./', '', $customFormats[$numFmtId]) ?? '';
                if (preg_match('/[ymd]/i', $code)) {
                    $dateStyles[$idx] = true;
                }
            }
        }

        return $dateStyles;
    }

    private function xlsxColToIndex(string $cellRef): int
    {
        if (! preg_match('/^([A-Z]+)/i', $cellRef, $m)) {
            return 0;
        }

        $letters = strtoupper($m[1]);
        $index = 0;
        for ($i = 0; $i < strlen($letters); $i++) {
            $index = $index * 26 + (ord($letters[$i]) - ord('A') + 1);
        }

        return $index - 1;
    }

    /**
     * @return array{0: array<int, string>, 1: array<int, array<string, string>>}
     */
    private function parseCsv(string $contents): array
    {
        // Strip UTF-8 BOM if present
        $contents = preg_replace('/^\xEF\xBB\xBF/', '', $contents) ?? $contents;
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $contents);
        rewind($stream);

        $headers = fgetcsv($stream);
        if (! is_array($headers)) {
            fclose($stream);

            return [[], []];
        }

        $headers = array_map(fn ($h) => trim((string) $h), $headers);
        $rows = [];

        while (($line = fgetcsv($stream)) !== false) {
            if (count(array_filter($line, fn ($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }
            $row = [];
            foreach ($headers as $i => $header) {
                if ($header !== '') {
                    $row[$header] = trim((string) ($line[$i] ?? ''));
                }
            }
            $rows[] = $row;
            if (count($rows) >= 500) {
                break;
            }
        }

        fclose($stream);

        return [$headers, $rows];
    }

    /**
     * @return array<string, string>
     */
    private function mapHeadersWithHeuristic(array $headers, string $entityType): array
    {
        $mapping = [];
        foreach ($headers as $header) {
            $normalized = strtolower(trim($header));
            foreach (self::FIELD_ALIASES as $target => $aliases) {
                if ($entityType === ImportBatch::ENTITY_ORGANIZATION && in_array($target, ['first_name', 'last_name', 'full_name', 'ordination_type', 'ordination_date'], true)) {
                    continue;
                }
                if ($entityType !== ImportBatch::ENTITY_ORGANIZATION && in_array($target, ['name', 'website'], true)) {
                    continue;
                }
                if (in_array($normalized, $aliases, true)) {
                    $mapping[$header] = $target;
                    break;
                }
            }
        }

        return $mapping;
    }

    private function applyMapping(array $rawRow, array $mapping, string $entityType): array
    {
        $mapped = [];
        foreach ($rawRow as $col => $value) {
            if (isset($mapping[$col]) && $value !== '') {
                $mapped[$mapping[$col]] = $value;
            }
        }

        // Split full_name if present and first/last are missing
        if ($entityType !== ImportBatch::ENTITY_ORGANIZATION && empty($mapped['first_name']) && ! empty($mapped['full_name'])) {
            [$title, $first, $last] = $this->splitPersonName($mapped['full_name']);
            if ($title && empty($mapped['title'])) {
                $mapped['title'] = $title;
            }
            $mapped['first_name'] = $first;
            $mapped['last_name'] = $last;
        }

        return $mapped;
    }

    /**
     * @return array{0: ?string, 1: string, 2: string}
     */
    private function splitPersonName(string $raw): array
    {
        $raw = trim($raw);
        $title = null;
        if (preg_match('/^(Most Rev\.|Very Rev\.|Rev\.|Fr\.|Dcn\.|Msgr\.|Deacon|Sister|Sr\.|Brother|Br\.)\s+(.+)$/i', $raw, $m)) {
            $title = $m[1];
            $raw = trim($m[2]);
        }

        $parts = preg_split('/\s+/', $raw) ?: [];
        if (count($parts) === 1) {
            return [$title, $parts[0], ''];
        }

        $last = array_pop($parts) ?? '';
        $first = implode(' ', $parts);

        return [$title, $first, $last];
    }

    private function commitContact(array $data, ?string $jurisdictionId): string
    {
        $orgId = $this->resolveOrganizationId($data['organization_name'] ?? null);

        $contact = Contact::create([
            'owner_jurisdiction_id' => $jurisdictionId,
            'organization_id' => $orgId,
            'title' => $data['title'] ?? null,
            'first_name' => $data['first_name'] ?? '',
            'last_name' => $data['last_name'] ?? '',
            'role' => $data['role'] ?? 'Contact',
            'email' => $data['email'] ?? null,
            'secondary_email' => $data['secondary_email'] ?? null,
            'phone' => $data['phone'] ?? null,
            'secondary_phone' => $data['secondary_phone'] ?? null,
            'notes' => $data['notes'] ?? null,
        ]);

        return (string) $contact->id;
    }

    private function commitOrganization(array $data, ?string $jurisdictionId, ?string $defaultOrgTypeId): string
    {
        $typeId = $defaultOrgTypeId;
        if (! empty($data['entity_type_name'])) {
            $match = EntityType::query()
                ->where('base_entity', EntityType::BASE_ORGANIZATION)
                ->whereRaw('LOWER(name) = ?', [mb_strtolower(trim($data['entity_type_name']))])
                ->value('id');
            if ($match) {
                $typeId = $match;
            }
        }

        $address = array_filter([
            'street' => $data['street'] ?? null,
            'city' => $data['city'] ?? null,
            'state' => $data['state'] ?? null,
            'zip' => $data['zip'] ?? null,
        ]);

        $org = Organization::create([
            'jurisdiction_id' => $jurisdictionId,
            'entity_type_id' => $typeId,
            'name' => $data['name'] ?? 'Unnamed Organization',
            'email' => $data['email'] ?? null,
            'secondary_email' => $data['secondary_email'] ?? null,
            'phone' => $data['phone'] ?? null,
            'secondary_phone' => $data['secondary_phone'] ?? null,
            'website' => $data['website'] ?? null,
            'address' => $address ?: null,
        ]);

        return (string) $org->id;
    }

    private function commitClergy(array $data, ?string $jurisdictionId): string
    {
        $contactId = $this->commitContact([
            ...$data,
            'title' => $data['title'] ?? 'Rev.',
            'role' => $data['role'] ?? 'Priest',
        ], $jurisdictionId);

        $order = strtolower(trim((string) ($data['ordination_type'] ?? 'priest')));
        if (! in_array($order, [
            Clergy::ORDINATION_PRIEST,
            Clergy::ORDINATION_DEACON_PERMANENT,
            Clergy::ORDINATION_DEACON_TRANSITIONAL,
            Clergy::ORDINATION_BISHOP,
        ], true)) {
            $order = str_contains($order, 'bishop')
                ? Clergy::ORDINATION_BISHOP
                : (str_contains($order, 'deacon') ? Clergy::ORDINATION_DEACON_PERMANENT : Clergy::ORDINATION_PRIEST);
        }

        $clergy = Clergy::create([
            'contact_id' => $contactId,
            'status' => $data['status'] ?? Clergy::STATUS_ACTIVE,
            'ordination_type' => $order,
            'ordination_date' => $data['ordination_date'] ?? null,
            'bio' => $data['notes'] ?? null,
        ]);

        return (string) $clergy->id;
    }

    private function resolveOrganizationId(?string $orgName): ?string
    {
        $orgName = trim((string) $orgName);
        if ($orgName === '') {
            return null;
        }

        return Organization::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($orgName)])
            ->value('id');
    }

    private function hasGeminiKey(): bool
    {
        return ! empty(config('services.gemini.api_key'));
    }

    private function mapHeadersWithGemini(array $headers, string $entityType): array
    {
        $prompt = implode("\n", [
            "Map these spreadsheet headers for a Catholic {$entityType} import to canonical field names.",
            'Allowed target keys: '.implode(', ', array_keys(self::FIELD_ALIASES)),
            'Return ONLY a JSON object mapping source header -> target key. Omit columns that do not match.',
            'Headers: '.json_encode($headers),
        ]);

        $decoded = $this->callGeminiJson($prompt);

        return is_array($decoded) ? array_filter($decoded, fn ($v) => is_string($v) && isset(self::FIELD_ALIASES[$v])) : [];
    }

    private function extractRowsWithGemini(string $text, string $entityType): array
    {
        $prompt = implode("\n", [
            "Extract Catholic {$entityType} records from the directory text below.",
            'Allowed keys per record: '.implode(', ', array_keys(self::FIELD_ALIASES)),
            'Split honorifics like Rev., Fr., Dcn., Most Rev. into "title", and names into "first_name" and "last_name".',
            'Return ONLY a JSON array of objects (no markdown fences).',
            'Text:',
            mb_substr($text, 0, 20000),
        ]);

        $decoded = $this->callGeminiJson($prompt);

        return is_array($decoded) ? array_values(array_filter($decoded, 'is_array')) : [];
    }

    private function callGeminiJson(string $prompt): mixed
    {
        $apiKey = config('services.gemini.api_key');
        if (! $apiKey) {
            return null;
        }

        $baseUrl = rtrim((string) config('services.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta'), '/');
        $model = (string) config('services.gemini.model', 'gemini-4-hydrogen');

        try {
            $response = Http::timeout(25)
                ->withHeaders(['x-goog-api-key' => $apiKey])
                ->post("{$baseUrl}/interactions", [
                    'model' => $model,
                    'input' => $prompt,
                ]);

            if (! $response->successful()) {
                return null;
            }

            $json = $response->json();
            $rawText = (string) (
                data_get($json, 'outputs.0.text')
                ?? data_get($json, 'output.0.content.0.text')
                ?? data_get($json, 'candidates.0.content.parts.0.text')
                ?? ''
            );

            $cleaned = trim((string) preg_replace('/^```(?:json)?\s*|\s*```$/is', '', trim($rawText)));

            return json_decode($cleaned, true);
        } catch (\Throwable) {
            return null;
        }
    }
}
