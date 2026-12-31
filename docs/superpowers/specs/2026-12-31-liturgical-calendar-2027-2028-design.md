# Liturgical Calendar 2027–2028 (through Octave of Easter) — Design

## Intent & Scope

Provide a complete, accurate, gap-free USCCB liturgical calendar dataset for:

- **Liturgical Year 2027:** `2026-11-29` (First Sunday of Advent) through `2027-11-27` (Saturday of Week 34 in Ordinary Time) — replacing the current `liturgical_2027.json` which has 5 missing days, 3 duplicate dates, 9 garbled titles, and several misclassified ranks.
- **Liturgical Year 2028 (through Octave of Easter):** `2027-11-28` (First Sunday of Advent) through `2028-04-23` (Second Sunday of Easter / Divine Mercy Sunday), including leap day `2028-02-29`.

## Goals

- Deterministic Python generator (`scripts/generate_liturgical_calendar.py`) implementing the General Roman Calendar + US Proper Calendar rules (Gregorian Computus, movable feasts, seasons, colors, ranks, LOTH volumes, and liturgical transfers).
- Clean JSON matching the existing `liturgical_calendar_events` schema (`date`, `title`, `rank`, `color`, `color_hex`, `season`, `year`, `readings`, `notes`, `metadata`).
- Zero missing or duplicate dates across both `2026-11-29` – `2027-11-27` and `2027-11-28` – `2028-04-23`.
- Preserve existing verified readings/lectionary citations from the current `liturgical_2027.json` where dates match; leave new/missing entries cleanly structured for `php artisan liturgy:enrich-readings`.
- Generate `loth_volumes_2028.json` and update `LiturgicalCalendarSeeder.php` (and `LiturgicalCalendarController.php` fallback list) to include 2028.
- Automated verification script (Python) checking date continuity, uniqueness, required fields, colors, ranks, seasons, and key feast/transfer dates.

## Non-Goals

- No UI redesign of `Calendar/Index.vue` or `Dashboard.vue`.
- No live scraping of USCCB readings in this task (use existing `liturgy:enrich-readings` command when network/PHP environment is available).
- No changes to the database schema (`liturgical_calendar_events`).

## Anti-Goals

- Keeping duplicate dates, missing Triduum days (Holy Thursday/Holy Saturday), or garbled PDF-scraped titles.

## Approaches Considered

1. **Algorithmic generator (chosen)** — Deterministic Python script implementing General Roman + US Proper rules, reusing existing 2027 reading citations where available. Zero PDF parsing fragility, gap-free output, reusable for future years.
2. **Fix PDF extractor + add 2028 PDF** — Repair `extract_liturgical_calendar.py` and source a `2028cal.pdf`. Rejected because no 2028 PDF is in the repo and PDF scraping is brittle.
3. **Manual JSON patch** — Hand-edit the defects and manually author `2027-11-28` – `2028-04-23`. Rejected because it is error-prone and non-reusable.

## Key Decisions (Builder Calls)

- **End date:** `2028-04-23` (Second Sunday of Easter / Divine Mercy Sunday, completing the Octave of Easter), as requested.
- **2028 leap day:** `2028-02-29` is handled naturally as Tuesday before Ash Wednesday (`2028-03-01`).
- **2028 transfers:** St. Joseph (`2028-03-19` falls on the 3rd Sunday of Lent) transfers to Monday `2028-03-20`. Annunciation (`2028-03-25`) falls outside Holy Week and is observed on `2028-03-25`.
- **US Proper Calendar & Obligations:**
  - All fixed US Proper memorials/optional memorials/feasts (Elizabeth Ann Seton Jan 4, John Neumann Jan 5, André Bessette Jan 6, Day of Prayer for the Legal Protection of Unborn Children Jan 22, Marianne Cope Jan 23, Katharine Drexel Mar 3, Damien de Veuster May 10, Isidore May 15, Junípero Serra Jul 1, Kateri Tekakwitha Jul 14, Camillus de Lellis Jul 18, Peter Claver Sep 9, Bl. Francis Xavier Seelos Oct 5, Bl. Marie Rose Durocher Oct 6, North American Martyrs Oct 19, Paul of the Cross Oct 20, Frances Xavier Cabrini Nov 13, Rose Philippine Duchesne Nov 18, Bl. Miguel Agustín Pro Nov 23, Juan Diego Dec 9, Our Lady of Guadalupe Dec 12).
  - US movable/transferred observances: Epiphany (Sunday Jan 2–8), Ascension (Thursday vs. Sunday province note in 2027), Corpus Christi (Sunday after Trinity), Thanksgiving Day (4th Thursday of November), Independence Day (Jul 4 note).
  - US precedence & abrogation rules: `2027-12-12` (Our Lady of Guadalupe superseded by 3rd Sunday of Advent / Gaudete Sunday); `2028-01-01` (Mary, Mother of God on Saturday — obligation abrogated in the US per USCCB norms).
- **Optional memorials:** Primary liturgical celebration uses the higher-ranked day; optional memorials are stored in `metadata.optional_memorial` with the day rank `optional_memorial` (matching existing schema conventions).
- **Schema compatibility:** `LiturgicalCalendarEvent::RANK_PRIORITY`, `COLOR_MAP`, and existing migration enums are respected verbatim.

## Deliverables

1. `scripts/generate_liturgical_calendar.py`
2. Updated `laravel/database/seeders/data/liturgical_2027.json` (364 unique days: `2026-11-29` – `2027-11-27`)
3. New `laravel/database/seeders/data/liturgical_2028.json` (148 unique days: `2027-11-28` – `2028-04-23`)
4. New `laravel/database/seeders/data/loth_volumes_2028.json`
5. Updated `laravel/database/seeders/LiturgicalCalendarSeeder.php` to seed `liturgical_2028.json`
6. Updated `laravel/app/Http/Controllers/LiturgicalCalendarController.php` `getLothRanges()` to include `2028`
7. Updated `laravel/tests/Feature/LiturgicalCalendarTest.php` covering 2027/2028 range & LOTH data (runnable where PHP is available)
