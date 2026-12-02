/*
 | Times in a clinic's own time zone, wherever the screen is (the calendar's grid is the location's day).
 |   zonedIso('2026-12-03', 855, 'America/Denver') → '2026-12-03T21:15:00.000Z'  (2:15 PM in Denver)
 |   clockLabel(855) → '2:15 PM'
 */

/** Minutes the zone is ahead of UTC at that moment (negative west of Greenwich). */
function offsetMinutes(date, timeZone) {
    const parts = Object.fromEntries(
        new Intl.DateTimeFormat('en-US', { timeZone, hourCycle: 'h23', year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', second: '2-digit' })
            .formatToParts(date)
            .map((p) => [p.type, p.value]),
    );
    return (Date.UTC(parts.year, parts.month - 1, parts.day, parts.hour, parts.minute, parts.second) - date.getTime()) / 60000;
}

/** The instant (UTC ISO) of a local day and minute in the zone; right across daylight-saving changes. */
export function zonedIso(date, minute, timeZone) {
    const [y, m, d] = date.split('-').map(Number);
    const asIfUtc = Date.UTC(y, m - 1, d, Math.floor(minute / 60), minute % 60);
    let instant = asIfUtc - offsetMinutes(new Date(asIfUtc), timeZone) * 60000;
    instant = asIfUtc - offsetMinutes(new Date(instant), timeZone) * 60000; // the offset at the moment itself
    return new Date(instant).toISOString();
}

/** 855 → "2:15 PM" */
export const clockLabel = (minute) => `${Math.floor(minute / 60) % 12 || 12}:${String(minute % 60).padStart(2, '0')} ${minute < 720 ? 'AM' : 'PM'}`;
