# Holy See, Roman Curia & Cardinals — Universal Church Reference & Correspondence Design

## Intent & Scope

Add the **Pope, Roman Curia (*Praedicate Evangelium*), Apostolic Nunciature to the United States, and Cardinals** to **DRM Catholic** as a foundational, read-only **Universal Church** reference layer that:
- Stays completely separated from each diocese's day-to-day local Contacts, Clergy, and Organizations.
- Lets diocesan staff browse all Curial Dicasteries, Tribunals, Secretariats, Economic Bodies, Offices, and Cardinals — with official mailing addresses, canonical competencies, pre-2022 former names, and links.
- Enables each diocesan tenant to log **private, tenant-scoped correspondence and follow-up tasks** (`ActivityTimeline`) directly against any Curial institution or the Apostolic Nunciature.

## Architectural Pattern (Mirrors `UsccbCommitteeSeeder`)

1. **External Locked Jurisdiction:**
   - `Jurisdiction` record: **`The Holy See (Apostolic See)`** (`type = 'holy_see'`, `province = 'Universal Church'`, `region = 'Holy See'`, `city = 'Vatican City'`, `state = 'VA'`, `bishop = 'Pope Leo XIV'`, `is_external = true`, `locked = true`).
   - Because `TenantScope` filters `/organizations` to the user's `currentTeam->jurisdiction_id`, Holy See organizations never clutter a diocese's local directory.
   - `/jurisdictions` also excludes `type = 'holy_see'` so the US Dioceses directory stays focused on US jurisdictions.

2. **Roman Curia & Apostolic Nunciature (`Organization` rows under Holy See):**
   - Seeded idempotently from `database/seeders/data/holy_see_curia.json` via `HolySeeSeeder` (29 institutions total).
   - Grouped by `custom_data.curia_group`:
     - `supreme_pontiff` (2): Office of the Supreme Pontiff (**Pope Leo XIV**) & Apostolic Nunciature to the United States (**Most Rev. Gabriele Giordano Caccia**, Washington, DC)
     - `secretariat` (1): Secretariat of State (**Cardinal Pietro Parolin**)
     - `dicastery` (16): All 16 Dicasteries per *Praedicate Evangelium* (2022)
     - `tribunal` (3): Apostolic Penitentiary, Supreme Tribunal of the Apostolic Signatura, Tribunal of the Roman Rota
     - `economic` (4): Council for the Economy, Secretariat for the Economy, APSA, Office of the Auditor General
     - `office` (3): Prefecture of the Papal Household, Office for the Liturgical Celebrations of the Supreme Pontiff, Camerlengo of the Holy Roman Church

3. **Canonical Universal Church Roles (`RoleDefinition`):**
   - New category constant `RoleDefinition::CATEGORY_UNIVERSAL_HOLY_SEE = 'universal_holy_see'`.
   - 12 roles appended to `diocesan_roles.json` with `scope: "diocesan"`.

4. **Cardinals Reference Directory (`holy_see_cardinals.json`):**
   - Maintainable JSON dataset surfaced in the **Cardinals** tab of `/holy-see` (verified US Cardinals + key Curial heads).

5. **Private Per-Tenant Correspondence Timeline:**
   - `ActivityController::store()` accepts `subject_type = 'holy_see_org'`, resolves the external locked `Organization` explicitly, and stores the `Activity` with `subject_type = Organization::class`.
   - `TenantObserver` tags `activities.jurisdiction_id` with the user's `currentTeam->jurisdiction_id`, keeping every diocese's correspondence 100% isolated from other tenants.
   - `DashboardController` resolves open tasks on Holy See organizations to `route('holy-see.show', $org->id)`.

## Deliverables

1. `laravel/database/seeders/data/holy_see_curia.json` & `holy_see_cardinals.json`
2. `laravel/database/seeders/HolySeeSeeder.php`
3. `RoleDefinition::CATEGORY_UNIVERSAL_HOLY_SEE` + 12 roles in `diocesan_roles.json`
4. `ActivityController.php`, `DashboardController.php`, `JurisdictionController.php` updates
5. `HolySeeController.php` + routes (`/holy-see`, `/holy-see/institutions/{organizationId}`)
6. `HolySee/Index.vue`, `HolySee/Show.vue`, `AppLayout.vue`, `Roles/Index.vue` updates
7. `tests/Feature/HolySeeTest.php` + updated role count assertions
