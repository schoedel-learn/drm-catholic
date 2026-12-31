# Constituent Activity Timeline & Follow-Up Tasks — Design

## Intent & Scope

Turn **DRM Catholic** from a relational directory into a daily diocesan CRM by adding a **polymorphic, mobile-first Activity Timeline** for documenting interactions and follow-up tasks across **Contacts**, **Organizations**, and **Clergy**.

## Goals

- Single tenant-scoped `activities` table (using `TenantScope` + `TenantObserver`) linked polymorphically (`subject_type`, `subject_id`) to `Contact`, `Organization`, and `Clergy`.
- Activity types tailored for diocesan work:
  - `note` — internal documentation / pastoral note
  - `call` — phone call log
  - `email` — email correspondence log
  - `meeting` — in-person or virtual meeting
  - `visit` — parish/school/hospital pastoral visit
  - `task` — follow-up reminder with optional `due_at`, `assigned_to`, and `completed_at`
- Chronological vertical timeline UI (`ActivityTimeline.vue`) shared across `Contacts/Show.vue`, `Organizations/Show.vue`, and `Clergy/Show.vue`:
  - Mobile-first quick-log bar (large ≥44px touch-friendly type pills + inline expandable form — never obscures the page).
  - Type filter chips (`All`, `Notes`, `Calls`, `Emails`, `Meetings`, `Visits`, `Tasks`) + quick toggle to show open tasks.
  - One-tap **Complete / Reopen** toggle for tasks, **Pin** important entries to the top, and **Delete** (with confirmation).
  - Color + icon + text labels (never color alone) matching the app's high-contrast `slate` design system.
- Surface **Open & Overdue Follow-Up Tasks** card on `Dashboard.vue` linking straight back to the constituent's profile.
- Feature tests covering creation, polymorphism, task completion, pinning, deletion, and strict tenant isolation.

## Non-Goals

- No outbound email sending (SMTP/IMAP sync) or file attachments in this first pass.
- No rich-text editor (clean multiline text keeps mobile logging fast and safe).
- No modification to existing `CalendarEvent` records.

## Approaches Considered

1. **Polymorphic `activities` table + unified `ActivityTimeline.vue` (chosen)** — Single schema, single controller, single reusable mobile-first component embedded on Contact, Organization, and Clergy profiles, plus a Dashboard tasks widget. Fast, consistent, and ready for future attachments or email logging.
2. **Separate `contact_notes` / `org_notes` / `tasks` tables** — Rejected due to duplicate logic and harder cross-constituent Dashboard task queries.

## Data Model (`activities`)

| Column | Type | Notes |
|---|---|---|
| `id` | bigint PK | |
| `jurisdiction_id` | foreignId → `jurisdictions` | Tenant-scoped via `TenantScope` + `TenantObserver` |
| `subject_type` | string (indexed) | `App\Models\Contact`, `Organization`, or `Clergy` |
| `subject_id` | unsignedBigInteger (indexed) | Composite index `(subject_type, subject_id, occurred_at)` |
| `type` | string (indexed) | `note`, `call`, `email`, `meeting`, `visit`, `task` |
| `title` | string (nullable) | Short summary / subject line |
| `body` | text | Documentation details |
| `occurred_at` | timestamp (indexed) | When the interaction occurred (defaults to `now()`) |
| `due_at` | timestamp (nullable, indexed) | Optional due date for `task` |
| `completed_at` | timestamp (nullable) | Set when a `task` is marked complete |
| `is_pinned` | boolean (default false) | Pinned items float to top of timeline |
| `created_by` | foreignId → `users` (nullable) | Author |
| `assigned_to` | foreignId → `users` (nullable) | Optional owner for `task` |
| `timestamps` | | |

## API / Routes (Inertia / JSON compatible)

- `POST /activities` (`activities.store`) — create activity/task on a constituent
- `PATCH /activities/{activity}` (`activities.update`) — toggle complete/reopen, pin/unpin, or edit text
- `DELETE /activities/{activity}` (`activities.destroy`) — remove activity

## Deliverables

1. Migration + `Activity` model + `ActivityPolicy`
2. `ActivityController` + routes in `routes/web.php`
3. Shared `activities()` MorphMany relation on `Contact`, `Organization`, `Clergy`
4. Mobile-first `ActivityTimeline.vue` embedded on `Contacts/Show.vue`, `Organizations/Show.vue`, `Clergy/Show.vue`
5. Open Follow-Up Tasks card on `Dashboard.vue` + `DashboardController.php`
6. `tests/Feature/ActivityTimelineTest.php`
