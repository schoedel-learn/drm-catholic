<?php

namespace App\Http\Controllers;

use App\Contracts\AiJsonClient;
use App\Models\ImportBatch;
use App\Models\ImportRow;
use App\Services\DataImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

class ImportController extends Controller
{
    public function __construct(private readonly DataImportService $importService) {}

    /**
     * Whether the server has an AI provider configured and permitted. A blocked
     * model (China-origin provenance guard) is logged and treated as unconfigured
     * so the import screens keep working in local mode.
     */
    private function isServerAiConfigured(): bool
    {
        try {
            return app(AiJsonClient::class)->configured();
        } catch (RuntimeException $e) {
            Log::warning('Optional AI disabled: '.$e->getMessage());

            return false;
        }
    }

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', ImportBatch::class);

        $team = $request->user()->currentTeam;
        $serverAiConfigured = $this->isServerAiConfigured();
        $tenantAiEnabled = (bool) ($team?->ai_enabled ?? false);

        return Inertia::render('Imports/Index', [
            'batches' => ImportBatch::query()
                ->with('creator:id,name')
                ->latest()
                ->limit(25)
                ->get(),
            'aiEnabled' => $serverAiConfigured && $tenantAiEnabled,
            'tenantAiEnabled' => $tenantAiEnabled,
            'aiServerConfigured' => $serverAiConfigured,
            'teamId' => $team?->id,
            'canUpdateTeam' => $team ? $request->user()->can('update', $team) : false,
            'userPermissions' => [
                'canCreate' => $team ? $request->user()->hasTeamPermission($team, 'create') : false,
                'canDelete' => $team ? $request->user()->hasTeamPermission($team, 'delete') : false,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', ImportBatch::class);

        $team = $request->user()->currentTeam;

        $validated = $request->validate([
            'entity_type' => ['required', Rule::in(ImportBatch::ENTITY_TYPES)],
            'source_type' => ['required', Rule::in(['csv', 'paste'])],
            'file' => ['required_if:source_type,csv', 'nullable', 'file', 'mimes:csv,txt,xlsx', 'max:10240'],
            'text' => ['required_if:source_type,paste', 'nullable', 'string', 'max:50000'],
            'use_ai_headers' => ['sometimes', 'boolean'],
        ]);

        $tenantAiEnabled = (bool) ($team?->ai_enabled ?? false);
        $useAiHeaderMapping = $tenantAiEnabled && $request->boolean('use_ai_headers');

        try {
            $batch = $validated['source_type'] === 'csv'
                ? $this->importService->stageCsvUpload(
                    $request->file('file'),
                    $validated['entity_type'],
                    $request->user()->id,
                    $team->jurisdiction_id,
                    $useAiHeaderMapping,
                )
                : $this->importService->stageTextImport(
                    (string) $validated['text'],
                    $validated['entity_type'],
                    $request->user()->id,
                    $team->jurisdiction_id,
                    'paste',
                    null,
                    $tenantAiEnabled,
                );
        } catch (RuntimeException $e) {
            return redirect()->back()->withErrors(['file' => $e->getMessage()]);
        }

        return redirect()->route('imports.show', $batch)
            ->with('success', "Staged {$batch->total_rows} rows for review.");
    }

    public function show(Request $request, ImportBatch $batch): Response
    {
        $this->authorize('view', $batch);

        $team = $request->user()->currentTeam;
        $batch->load(['creator:id,name', 'rows']);

        return Inertia::render('Imports/Show', [
            'batch' => $batch,
            'userPermissions' => [
                'canUpdate' => $team ? $request->user()->hasTeamPermission($team, 'update') : false,
                'canDelete' => $team ? $request->user()->hasTeamPermission($team, 'delete') : false,
            ],
        ]);
    }

    public function updateRow(Request $request, ImportBatch $batch, ImportRow $row): RedirectResponse
    {
        $this->authorize('update', $batch);

        $team = $request->user()->currentTeam;
        abort_unless($row->import_batch_id === $batch->id, 404);
        abort_if($batch->status === ImportBatch::STATUS_COMMITTED, 422, 'Committed batches cannot be edited.');

        $validated = $request->validate([
            'status' => ['sometimes', Rule::in([ImportRow::STATUS_READY, ImportRow::STATUS_SKIPPED])],
            'mapped_data' => ['sometimes', 'array'],
        ]);

        if (isset($validated['mapped_data'])) {
            $row->mapped_data = $validated['mapped_data'];
            if (! isset($validated['status'])) {
                [$status, $duplicateId, $issues] = $this->importService->evaluateRow(
                    $validated['mapped_data'],
                    $batch->entity_type,
                    $team->jurisdiction_id,
                );
                $row->status = $status;
                $row->duplicate_match_id = $duplicateId;
                $row->issues = $issues ?: null;
            }
        }

        if (isset($validated['status'])) {
            $row->status = $validated['status'];
        }

        $row->save();
        $batch->refreshCounts();

        return redirect()->back()->with('success', 'Row updated.');
    }

    public function commit(Request $request, ImportBatch $batch): RedirectResponse
    {
        $this->authorize('view', $batch);
        $this->authorize('create', ImportBatch::class);

        $team = $request->user()->currentTeam;
        abort_if($batch->status === ImportBatch::STATUS_COMMITTED, 422, 'Batch already committed.');

        $imported = $this->importService->commitBatch($batch, $team->jurisdiction_id);

        return redirect()->route('imports.show', $batch)
            ->with('success', "Imported {$imported} records into your diocese directory.");
    }

    public function destroy(Request $request, ImportBatch $batch): RedirectResponse
    {
        $this->authorize('delete', $batch);

        abort_if($batch->status === ImportBatch::STATUS_COMMITTED, 422, 'Committed batches cannot be deleted.');

        $batch->delete();

        return redirect()->route('imports.index')
            ->with('success', 'Draft import batch discarded.');
    }
}
