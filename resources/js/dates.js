/*
 | Dates as staff and clients type them (MM/DD/YYYY), read strictly: a date is taken only when it is
 | a real day, never guessed. <DateInput> uses these; "04121992" reads as April 12, 1992.
 |
 |   maskTypedDate('04121992')  → '04/12/1992'
 |   parseUsDate('4/12/1992')   → Date (April 12, 1992), parseUsDate('13/01/1992') → null
 |   localToday()               → '2026-12-03' (this device's day, not UTC's)
 */

/** A real calendar day, or null (Feb 30, month 13, a two-digit year…). */
function calendarDay(year, month, day) {
    if (year < 1000 || month < 1 || month > 12 || day < 1) {
        return null;
    }
    const date = new Date(year, month - 1, day);

    return date.getFullYear() === year && date.getMonth() === month - 1 && date.getDate() === day ? date : null;
}

/**
 * Digits get their slashes as they are typed: 0412 → 04/12, then 04/121992 → 04/12/1992. Text typed
 * another way (4/12/1992, 04-12-1992) is left as it is: parseUsDate reads it.
 */
export function maskTypedDate(text) {
    if (!/^(\d*|\d{2}\/\d*|\d{2}\/\d{2}\/?\d*)$/.test(text)) {
        return text;
    }
    const digits = text.replace(/\D/g, '').slice(0, 8);

    return [digits.slice(0, 2), digits.slice(2, 4), digits.slice(4)].filter(Boolean).join('/');
}

/** MM/DD/YYYY (or M/D/YYYY, with - or . between, or eight digits): the day, or null. */
export function parseUsDate(text) {
    const value = String(text ?? '').trim();
    const parts = /^\d{8}$/.test(value) ? [value.slice(0, 2), value.slice(2, 4), value.slice(4)] : value.split(/\s*[/.-]\s*/);
    if (parts.length !== 3 || !/^\d{1,2}$/.test(parts[0]) || !/^\d{1,2}$/.test(parts[1]) || !/^\d{4}$/.test(parts[2])) {
        return null;
    }

    return calendarDay(Number(parts[2]), Number(parts[0]), Number(parts[1]));
}

/** YYYY-MM-DD (what the server sends and expects): the day, or null. */
export function parseIsoDate(text) {
    const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(text ?? '').trim());

    return match ? calendarDay(Number(match[1]), Number(match[2]), Number(match[3])) : null;
}

/** Today on this device as YYYY-MM-DD (toISOString() would give UTC's day: tomorrow, on a US evening). */
export function localToday() {
    const now = new Date();

    return [now.getFullYear(), String(now.getMonth() + 1).padStart(2, '0'), String(now.getDate()).padStart(2, '0')].join('-');
}
