/**
 * Shared US date/time formatting helpers (en-US, MM/DD/YYYY or Mon D, YYYY).
 *
 * Date-only strings ("YYYY-MM-DD") and UTC-midnight ISO strings ("YYYY-MM-DDT00:00:00+00:00")
 * are parsed as local calendar dates so they never shift backward by a day in US timezones.
 */

const CALENDAR_DATE_PREFIX = /^(\d{4})-(\d{2})-(\d{2})(?:$|[T\s]00:00:00(?:\.0+)?(?:Z|[+-]00:00)?$)/;

export function parseLocalCalendarDate(value) {
    if (!value) return null;

    if (value instanceof Date) {
        return Number.isNaN(value.getTime()) ? null : value;
    }

    if (typeof value === 'string') {
        const trimmed = value.trim();
        const match = CALENDAR_DATE_PREFIX.exec(trimmed);
        if (match) {
            const [, y, m, d] = match;
            return new Date(Number(y), Number(m) - 1, Number(d));
        }

        const parsed = new Date(trimmed);
        return Number.isNaN(parsed.getTime()) ? null : parsed;
    }

    const parsed = new Date(value);
    return Number.isNaN(parsed.getTime()) ? null : parsed;
}

/**
 * Format a date as US numeric MM/DD/YYYY (e.g., "01/04/2027").
 */
export function formatUsDate(value, fallback = '') {
    const date = parseLocalCalendarDate(value);
    if (!date) return fallback;

    return date.toLocaleDateString('en-US', {
        month: '2-digit',
        day: '2-digit',
        year: 'numeric',
    });
}

/**
 * Format a date as US short-month form (e.g., "Jan 4, 2027" or "Mon, Jan 4").
 */
export function formatUsLongDate(value, options = {}, fallback = '') {
    const date = parseLocalCalendarDate(value);
    if (!date) return fallback;

    const defaults = {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
    };

    const merged = { ...defaults, ...options };
    Object.keys(merged).forEach((key) => {
        if (merged[key] === undefined) {
            delete merged[key];
        }
    });

    return date.toLocaleDateString('en-US', merged);
}

/**
 * Format a timestamp as US date + time (e.g., "Jan 4, 2027, 2:30 PM").
 */
export function formatUsDateTime(value, fallback = '') {
    if (!value) return fallback;
    const date = value instanceof Date ? value : new Date(value);
    if (Number.isNaN(date.getTime())) return fallback;

    return date.toLocaleString('en-US', {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
    });
}

/**
 * Format a calendar event date (no time / no UTC shift for all-day events).
 */
export function formatUsEventDate(isoString, allDay = false, fallback = '') {
    if (!isoString) return fallback;
    if (allDay) {
        return formatUsLongDate(isoString, {}, fallback);
    }
    return formatUsDateTime(isoString, fallback);
}

/**
 * Return today's local calendar date as "YYYY-MM-DD" for HTML date inputs.
 */
export function todayIsoLocal() {
    const now = new Date();
    const y = now.getFullYear();
    const m = String(now.getMonth() + 1).padStart(2, '0');
    const d = String(now.getDate()).padStart(2, '0');
    return `${y}-${m}-${d}`;
}
