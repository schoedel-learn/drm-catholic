# Staged Diocesan Data Import (CSV / Text / PDF + AI Mapping) — Design

## Intent & Scope

Give diocesan admins an easy, safe, mobile-first way to load their initial datasets (**spreadsheets first**, plus **PDF directories** and **pasted text**, with a path to API batch sync later) through a single **Staged Import → Review → Commit** workflow — reusing the existing Gemini Interactions API configuration and tenant isolation (`TenantScope` + `TenantObserver`).

## Goals

- Single tenant-scoped staging model (`import_batches` + `import_rows`) so **nothing writes directly to live tables without human approval**.
- Zero new required Composer dependencies for Phase 1:
  - **CSV upload** parsed natively with `fgetcsv()` (handles BOM, UTF-8, quoted fields, arbitrary headers).
  - **Smart heuristic + AI column mapping** (Gemini when `GEMINI_API_KEY` is configured; deterministic header-matching fallback when offline or unconfigured).
  - **PDF / pasted directory text** mode (sent to Gemini when configured to extract structured rows into the exact same staging table).
- Target entities: `contact`, `organization`, and `clergy` (auto-creating the underlying `Contact` for `clergy` and linking `organization_id` by name match when possible).
- Automatic **duplicate detection** inside the tenant:
  - Contacts / Clergy: email match (exact, lowercased) or `first_name + last_name` match.
  - Organizations: exact lowercased `name` match.
- Clean **Admin → Import Data** UI (`Imports/Index.vue` + `Imports/Show.vue`):
  - Upload step (choose target type `Contacts` / `Organizations` / `Clergy`, upload CSV or PDF or paste text).
  - Staged review screen (mobile-first cards + desktop table): confidence/status badges (`Ready`, `Duplicate`, `Needs Review`, `Approved`, `Skipped`, `Imported`), inline quick edit, row toggle (skip/approve), **Commit Approved Rows** button, and **Delete Draft Batch**.
- Feature tests verifying CSV upload, duplicate detection, selective approve/skip, commit into live tables, and strict tenant isolation.

## Non-Goals (Phase 1)

- No binary `.xlsx` parsing package required yet (clear UI hint: *"Export Excel as CSV, or paste directly"* — `phpspreadsheet` can be added as a fast follow-up).
- No live external CRM connectors (ParishSOFT/PDS/MinistryPlatform) in Phase 1 — same `import_batches` schema is ready for `/api/v1/imports` in Phase 2.
- No automatic Google Places lookup during import commit (keep commits fast and offline-safe).

## Data Model

### `import_batches`
- `id` (bigint PK)
- `jurisdiction_id` (foreignId → `jurisdictions`, tenant-scoped via `TenantScope` + `TenantObserver`)
- `created_by` (foreignId → `users`, nullable)
- `entity_type` (string: `contact` | `organization` | `clergy`)
- `source_type` (string: `csv` | `paste` | `pdf` | `api`)
- `filename` (string, nullable)
- `status` (string: `review` | `committed` | `failed`)
- `ai_used` (boolean, default false)
- `column_mapping` (json, nullable)
- `total_rows`, `ready_rows`, `duplicate_rows`, `imported_rows` (integers)
- `timestamps`

### `import_rows`
- `id` (bigint PK)
- `jurisdiction_id` (foreignId → `jurisdictions`, tenant-scoped via `TenantScope` + `TenantObserver`)
- `import_batch_id` (foreignId → `import_batches`, cascade delete)
- `row_number` (integer)
- `raw_data` (json)
- `mapped_data` (json)
- `status` (string: `ready` | `duplicate` | `needs_review` | `skipped` | `imported`)
- `duplicate_match_id` (string, nullable — UUID of matching existing record)
- `issues` (json, nullable — array of human-readable notes)
- `created_record_id` (string, nullable — UUID created upon commit)
- `timestamps`

## Routes (`auth` + team permission)

- `GET /imports` (`imports.index`) — upload form + recent import batches
- `POST /imports` (`imports.store`) — parse CSV/text/PDF, run AI/heuristic mapping + duplicate check, create staged batch
- `GET /imports/{batch}` (`imports.show`) — review & inline-edit staged rows
- `PATCH /imports/{batch}/rows/{row}` (`imports.rows.update`) — edit mapped data or toggle status (`ready` / `skipped`)
- `POST /imports/{batch}/commit` (`imports.commit`) — commit all approved rows in a DB transaction
- `DELETE /imports/{batch}` (`imports.destroy`) — discard an uncommitted draft batch

## Deliverables

1. Migration: `create_import_batches_and_rows_tables`
2. Models: `ImportBatch`, `ImportRow` (both added to `TenantScope::TENANT_COLUMNS`)
3. Service: `DataImportService` (CSV parser, deterministic fallback mapper, optional Gemini mapper/extractor, duplicate checker, transactional committer)
4. Controller: `ImportController` + routes in `routes/web.php` + **Admin → Import Data** link in `AppLayout.vue`
5. Views: `Imports/Index.vue` and `Imports/Show.vue` (matching the refreshed `slate` high-contrast design system)
6. Feature tests: `tests/Feature/DataImportTest.php`
