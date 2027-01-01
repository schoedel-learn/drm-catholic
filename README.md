# DRM Catholic

**Diocesan Relationship Manager (DRM)** built specifically for Catholic dioceses, archdioceses, eparchies, parishes, schools, and ministries in the United States.

DRM Catholic lives inside [`laravel/`](laravel/) and runs on **Laravel 13**, **PHP 8.4**, **Inertia.js + Vue 3**, **Tailwind CSS v4**, **Jetstream Teams** (multi-tenant workspaces), **Laravel Cashier (Stripe)**, **FrankenPHP**, and **PostgreSQL 16** (production) / **SQLite** (local development).

---

## What's Built Today

- **Multi-Tenant Diocesan Workspaces**
  - Strict per-diocese isolation enforced via `jurisdiction_id` and `TenantScope`
  - Role-based access (`Administrator`, `Editor`, `Viewer`), Two-Factor Authentication (2FA), and session management
  - Per-tenant custom diocesan logo upload (replaces the default DRM Catholic emblem)
  - Idempotent tenant onboarding via `php artisan tenant:provision`
- **Directory & Relationship Management**
  - **Contacts** with multi-select canonical roles, advanced filtering, saved views, bulk actions, custom fields, and CSV export
  - **Organizations** supporting parishes, schools, diocesan offices, departments, secretariats, apostolates, St. Vincent de Paul, Catholic Charities, religious houses, and custom Entity Types
  - **Clergy Directory** with ordination details, active/historical assignments, and parish links
  - **Global Search** (`Cmd/Ctrl+K`) across contacts, organizations, and clergy
- **Activity Timelines, Tasks & Email Reminders**
  - Chronological constituent timeline for notes, calls, emails, meetings, and assignable follow-up tasks
  - Dedicated **Tasks Inbox** with overdue navigation badges
  - Weekday reminder digest command (`php artisan drm:send-reminders`, scheduled weekdays at 7:30 AM)
- **Groups, Councils & Committees**
  - Track diocesan councils, boards, committees, and ministry cohorts with member rosters and CSV exports
- **Formation, Continuing Education & Certifications**
  - Manage diocesan courses, programs, multi-session dates, bulk enrollments/status updates, and CSV exports
  - Track adult certifications and Safe Environment completion/expiration dates with expiring-soon attention badges
- **U.S. Liturgical Calendar & Diocesan Event Attendance**
  - Full USCCB liturgical calendar from **2026 through the 2028 Easter Octave**, including U.S. proper days, liturgical colors, and optional scripture/psalm enrichment
  - Multi-day diocesan event grid on desktop and mobile-first list view on phones
  - 1-tap event attendance check-in, bulk add by group or organization, contact profile attendance history, and attendance CSV export
- **Public Form Builder & Review Queue**
  - Shareable no-login `/forms/{token}` links with custom fields, parish/organization pickers, and multi-select canonical role pickers
  - Per-form rate limiting, honeypot bot protection, optional expiration dates, and CSV exports
  - Optional **Review Mode** routing submissions into the tenant-scoped **Verification Queue** before updating live records
- **Staged Excel / CSV Data Import**
  - Upload `.xlsx` or `.csv` spreadsheets (up to 500 rows per batch) with 100% local smart header matching, O(1) duplicate detection, row-level staging review, and chunked commits
  - Optional opt-in AI extraction for pasted directory text (disabled by default per diocese)
- **Shared Reference Catalogs (Read-Only)**
  - **U.S. Dioceses, Archdioceses & Eparchies** (`JurisdictionSeeder`) with USCCB region/province filtering
  - **Canonical Diocesan Roles** (`RoleDefinitionSeeder`) with Latin/canon references and alias search
  - **USCCB Committees** (`UsccbCommitteeSeeder`)
  - **The Holy See, Roman Curia & Cardinals** (`HolySeeSeeder`) — read-only, slug-synced reference directory citing official sources (`vatican.va`, `press.vatican.va`, `nuntiususa.org`), kept accurate via automated weekly Pull Request checks
- **Privacy-First & Opt-In AI Controls**
  - Plain-English [`/privacy-policy`](laravel/resources/markdown/policy.md) and [`/terms-of-service`](laravel/resources/markdown/terms.md) linked from Welcome, Login, app footer, and public forms
  - **AI is OFF by default** for every diocese (`Local Mode — No AI`), toggleable per tenant in **Team Settings → Privacy & Optional AI Assistance**
  - Spreadsheet imports stay 100% local; even when opted in, AI header matching sends **column titles only** — never constituent rows, names, emails, or phones
  - Zero background AI scanning and mandatory human review before live records change
- **Stripe Billing & Subscriptions (Admin)**
  - Team-level subscriptions via **Laravel Cashier** under **Admin → Billing & Subscription** (`/billing`, restricted to diocese administrators / team owners)
  - Stripe Hosted Checkout, Customer Billing Portal (cards & ACH), grace-period cancel/resume, invoice history, and CSRF-exempt `/stripe/webhook`
- **Mobile-First Experience**
  - Responsive card views across all directories and admin tables alongside desktop tables
  - Consistent U.S. month-day-year (`MM/DD/YYYY`) date formatting and accessible in-app confirmation dialogs

---

## Architecture & Core Models

`laravel/` is the sole runtime and source of truth for DRM Catholic. Key database-backed models include:

| Model | Purpose |
| --- | --- |
| `Jurisdiction` | Diocesan tenant boundary (plus locked external references for USCCB and the Holy See) |
| `Team` | Multi-tenant Jetstream workspace (`jurisdiction_id`, `logo_path`, `ai_enabled`, Stripe Cashier `Billable`) |
| `EntityType` | Configurable classifications (parish, school, office, department, secretariat, apostolate, SVDP, custom) |
| `Organization` / `Contact` | Core directory entities extended dynamically via `CustomField` / `custom_data` |
| `ContactPosition` | Multi-role links between contacts, organizations, and canonical `RoleDefinition` entries |
| `Clergy` / `ClergyAssignment` | Ordained ministry records and time-bounded parish/office assignments |
| `Activity` | Constituent timeline entries and assignable follow-up tasks |
| `Group` | Diocesan councils, committees, boards, and ministry cohorts |
| `FormationProgram` / `ContactCertification` | Continuing education programs, sessions, enrollments, and certification expirations |
| `CalendarEvent` / `LiturgicalCalendarEvent` | Diocesan events with attendance tracking alongside the USCCB liturgical calendar |
| `Form` / `FormSubmission` / `VerificationFlag` | Public update forms and human-reviewed change queue |
| `ImportBatch` / `ImportRow` | Safe staging queue for Excel/CSV (and optional AI text) imports |
| `RoleDefinition` | Canonical diocesan/parish/dual-org/Universal Church role catalog |

---

## Getting Started (Local Development)

### Prerequisites

- PHP >= 8.4
- [Composer](https://getcomposer.org/)
- Node.js >= 24 and < 25, with npm >= 11 (see [`.nvmrc`](.nvmrc))
- *(Optional on Windows/macOS)* [Laravel Herd](https://herd.laravel.com/)

### Quick Start

```bash
git clone https://github.com/schoedel-learn/drm-catholic.git
cd drm-catholic/laravel
composer run setup
composer run dev
```

`composer run setup` creates `.env` (if missing), prepares the local SQLite database, preserves any existing `APP_KEY`, runs migrations, seeds preview data, and builds frontend assets. Open `http://127.0.0.1:8000` (or your Herd URL, e.g., `http://drm-catholic.test`).

### Key Environment Variables

See [`laravel/.env.example`](laravel/.env.example) for the complete list:

| Variable | Purpose |
| --- | --- |
| `DEMO_MODE` | Enables the read-only/resetting public demo banner and one-click demo sign-in (`false` in production) |
| `GOOGLE_PLACES_API_KEY` | Optional — enables parish location search via Google Places |
| `OLLAMA_API_KEY` / `OLLAMA_MODEL` / `OLLAMA_BASE_URL` | Optional — Ollama Cloud key for opt-in AI text parsing, header-only CSV matching, and website checks (default `gemma4:31b`, an actively maintained non-China-origin model; prompts are not logged or trained on). `OLLAMA_BASE_URL` defaults to `https://ollama.com` and can target a local Ollama daemon instead. Use non-China-origin model families (gemma4, gpt-oss, mistral, nemotron) |
| `MAIL_*` | SMTP settings (production uses SendGrid at `smtp.sendgrid.net:587`) |
| `STRIPE_KEY` / `STRIPE_SECRET` / `STRIPE_WEBHOOK_SECRET` | Optional — enables live Stripe billing under `/billing` |
| `STRIPE_PRICE_*` | Recurring Stripe Price IDs for Diocesan Standard and Archdiocesan / Enterprise (monthly & annual) |

---

## Key Artisan Commands

| Command | Description |
| --- | --- |
| `php artisan tenant:provision --jurisdiction="..." --email="..." --name="..."` | Idempotently provision a new diocesan workspace and admin account |
| `php artisan drm:send-reminders` | Send weekday email digests for overdue tasks and expiring certifications |
| `php artisan holy-see:sync-catalog [--only=all] [--write] [--report=path]` | Deterministically check official `vatican.va` / `nuntiususa.org` sources (dry-run by default) |
| `php artisan liturgy:enrich-readings --from=YYYY-MM-DD --to=YYYY-MM-DD` | Enrich liturgical calendar entries with scripture citations and psalm refrains |
| `php artisan drm:verify-websites [--jurisdiction=...] [--limit=5]` | Queue `VerificationFlag` diffs from public diocesan websites |

---

## Implemented API & MCP Endpoints

All implemented REST API routes live in [`laravel/routes/api.php`](laravel/routes/api.php):

- `GET /api/v1/health` — Readiness & database health check
- `GET /api/v1/dioceses/search` — Search dioceses (`query`, `limit`, `include_external`)
- `GET /api/v1/roles` — List and filter canonical diocesan roles
- `GET /api/v1/google-places/search` — Text search via Google Places (requires `GOOGLE_PLACES_API_KEY`)
- `GET /api/v1/google-places/details` — Place details by `place_id` (requires `GOOGLE_PLACES_API_KEY`)
- `GET|POST /api/v1/contacts/{contact}/positions` *(Sanctum auth)* — List/create contact positions
- `PATCH|DELETE /api/v1/contact-positions/{position}` *(Sanctum auth)* — Update/delete contact positions

### MCP Server (Model Context Protocol)

The Laravel app also exposes an MCP server with tools for parish and Google Places workflows:

| Tool | Description |
| --- | --- |
| `ping` | Health check |
| `search-parishes` / `get-parish` / `create-parish` / `update-parish` | Parish CRUD within a diocese |
| `search-google-places` / `get-google-place` / `create-parish-from-google-place` | Look up and create parishes from Google Places |

---

## Continuous Delivery & Google Cloud Production

DRM Catholic uses one deliberate pipeline: **Local workstation (Dev) → GitHub `main` (Staging / CI Gate + demo preview) → Google Cloud Run (Production)**, backed by an external managed PostgreSQL database (Neon free plan; no Cloud SQL), Cloud Storage (persistent diocesan logos), Secret Manager, Cloud Scheduler, and SendGrid SMTP.

- **Development** happens in the workstation checkout on feature branches.
- **`main`** is the staging/review branch: protected, PR-only, gated by CI, and every merge refreshes the disposable Cloud Run demo preview. The demo preview always runs with AI disabled (`DEMO_MODE=true` forces the null AI driver), so public demo traffic can never spend Ollama Cloud credits.
- **Production (`drm.catholic.work`)** is never deployed automatically from `main`. Release it on purpose with a `v*` tag or a manual **Run workflow** dispatch; the workflow pauses at the `production` GitHub Environment for the required reviewer approval.

Full setup instructions (including GoDaddy DNS for `drm.catholic.work` and Stripe webhooks) are in [`docs/gcp-production-deployment.md`](docs/gcp-production-deployment.md).

### GitHub Actions Workflows

| Workflow | Purpose |
| --- | --- |
| [`ci.yml`](.github/workflows/ci.yml) | Runs PHPUnit & PostgreSQL 16 migrations, Pint, ESLint, Prettier, Vite build, Docker smoke test, and Composer/npm audits |
| [`codeql.yml`](.github/workflows/codeql.yml) | Automated security code scanning |
| [`deploy-demo.yml`](.github/workflows/deploy-demo.yml) | Deploys the disposable Cloud Run demo preview on pushes to `main` |
| [`deploy-prod.yml`](.github/workflows/deploy-prod.yml) | Promotes to Google Cloud Run production only on a `v*` tag or manual dispatch, with required reviewer approval on the `production` environment (runs `migrate --force`, syncs `HolySeeSeeder`, verifies `/api/v1/health`, and rolls back on failure) |
| [`sync-holy-see.yml`](.github/workflows/sync-holy-see.yml) | Weekly Monday check of official Vatican & Nunciature sources that opens a review Pull Request only when validated diffs exist |

---

## Project Structure

```text
drm-catholic/
├── .github/workflows/    # CI, CodeQL, demo/prod deploys, weekly Holy See sync PR
├── docs/                 # Deployment guide, security checklist, liturgical source docs
├── laravel/              # Sole Laravel 13 + Inertia/Vue 3 application
│   ├── app/              # Controllers, models, policies, services, console commands
│   ├── config/           # App, billing (Stripe), holy_see, ai_verification, jetstream
│   ├── database/         # Migrations, seeders, and JSON reference catalogs
│   ├── resources/        # Vue 3 pages/components, Markdown policy & terms, CSS
│   ├── routes/           # web.php, api.php, console.php, ai.php (MCP)
│   ├── scripts/          # Cloud Run startup scripts & GCP bootstrap script
│   ├── tests/            # PHPUnit feature & unit test suites
│   ├── Dockerfile        # Disposable Cloud Run demo image
│   └── Dockerfile.prod   # Production Cloud Run image (PostgreSQL + GCS logos)
├── CONTRIBUTING.md
├── LICENSE
└── README.md
```

---

## Roadmap

### Completed
- [x] Multi-tenant diocesan workspaces (Jetstream Teams + strict `TenantScope`)
- [x] PostgreSQL 16 production container & Google Cloud Run deployment pipeline
- [x] Contacts, Organizations, Clergy, Roles, Groups, Formation & Certifications
- [x] Activity timelines, follow-up tasks & scheduled weekday email reminders
- [x] U.S. liturgical calendar (2026–2028 Easter Octave) & diocesan event attendance
- [x] Public Form Builder with Review Queue & Verification Flags
- [x] Staged Excel/CSV data imports with duplicate detection
- [x] Read-only Holy See, Roman Curia & Cardinals directory with automated PR sync
- [x] Plain-English Privacy Policy, Terms of Service & per-diocese AI opt-in controls
- [x] Team-level Stripe billing & subscriptions (Laravel Cashier)
- [x] Mobile-first UI with US date formatting and accessible confirmation dialogs

### Planned Next
- [ ] First production launch on `drm.catholic.work` (GCP Cloud Run + Neon PostgreSQL + SendGrid + Stripe live keys)
- [ ] Expanded diocesan reporting & analytics dashboards
- [ ] Deeper USCCB & parish directory integration workflows
- [ ] Expanded REST API endpoints for authorized external integrations
- [ ] Optional ACH invoice workflows tailored for diocesan finance offices

---

## Contributing & License

Please read [CONTRIBUTING.md](CONTRIBUTING.md) before submitting pull requests. This project is licensed under the MIT License — see [LICENSE](LICENSE).
