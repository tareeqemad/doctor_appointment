<?php

namespace App\Support\Imports;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterval;
use DateTimeZone;
use Illuminate\Support\Str;
use Throwable;

/**
 * Reads an iCalendar file (.ics, RFC 5545) as a practice system's calendar feed writes it, into the
 * sessions it holds: each with its own key (the entry's UID, and for a repeating entry which week),
 * when it starts and ends, what it says, and whether it was cancelled. A repeating entry gives each of
 * its sessions from now on (weekly, every other week, daily, on extra dates; a week taken out or moved
 * is honoured), however long ago it began. Nothing is dropped without a word: an entry this can't place
 * in time (all day, an unknown time zone, a pattern it can't read, a second entry with the same UID) is
 * still a session, with the reason it can't be booked.
 */
final class IcsCalendar
{
    /** Time zones some systems write by their Windows or display name, as the IANA zone they mean. */
    private const NAMED_ZONES = [
        'eastern' => 'America/New_York',
        'central' => 'America/Chicago',
        'us mountain' => 'America/Phoenix',
        'arizona' => 'America/Phoenix',
        'east-indiana' => 'America/Indiana/Indianapolis',
        'mountain' => 'America/Denver',
        'pacific' => 'America/Los_Angeles',
        'alaska' => 'America/Anchorage',
        'alaskan' => 'America/Anchorage',
        'hawaii' => 'Pacific/Honolulu',
        'hawaiian' => 'Pacific/Honolulu',
        'atlantic' => 'America/Halifax',
        'us eastern' => 'America/Indiana/Indianapolis',
    ];

    /** BYDAY's and WKST's days, ISO-numbered. */
    private const WEEKDAYS = ['MO' => 1, 'TU' => 2, 'WE' => 3, 'TH' => 4, 'FR' => 5, 'SA' => 6, 'SU' => 7];

    /** The most sessions one repeating entry gives from now on (every day for a year and more). */
    private const MOST_REPEATS = 400;

    /** The most times a repeating entry with a COUNT is followed from its start (its count holds the past ones too). */
    private const MOST_STEPS = 20000;

    /**
     * @param  string  $timezone  the clinic's: for a time written with no zone at all (a "floating" time)
     * @param  CarbonImmutable  $from  repeating entries give their sessions from here (those ending after it)
     * @param  CarbonImmutable  $until  and up to here
     * @return list<array{key: string, starts_at: ?CarbonImmutable, ends_at: ?CarbonImmutable, summary: string, description: string, is_cancelled: bool, problem: ?string}>
     */
    public static function sessions(string $ics, string $timezone, CarbonImmutable $from, CarbonImmutable $until): array
    {
        $events = self::events($ics);
        $zones = self::zoneNames($ics);
        $read = fn (array $event) => self::read($event, $timezone, $zones);

        // a week of a repeating entry moved or cancelled on its own: the same UID, with the week it replaces
        $overrides = collect($events)->filter(fn (array $event) => isset($event['RECURRENCE-ID']))
            ->mapWithKeys(fn (array $event) => [self::occurrenceKey($event['UID'][0]['value'] ?? '', self::moment($event['RECURRENCE-ID'][0], $timezone, $zones)['at']) => $read($event)]);

        $sessions = [];
        foreach ($events as $event) {
            if (isset($event['RECURRENCE-ID'])) {
                continue;   // placed where its week was, below (or on its own if that week isn't found)
            }
            $session = $read($event);
            if (! isset($event['RRULE']) || $session['problem'] !== null) {
                $sessions[] = $session;

                continue;
            }
            foreach (self::repeats($event, $session, $from, $until, $timezone, $zones) as $week) {
                $sessions[] = $overrides->pull($week['key']) ?? $week;
            }
        }

        // two entries with one UID (and the same week) can't both be followed on a later import: the second waits for a person
        $seen = [];

        return collect([...$sessions, ...$overrides->values()])->map(function (array $session) use (&$seen) {
            $times = $seen[$session['key']] = ($seen[$session['key']] ?? 0) + 1;

            return $times === 1 ? $session : [...$session, 'key' => "{$session['key']}#{$times}", 'problem' => $session['problem'] ?? 'Another entry of the old calendar has the same ID (UID): book it by hand'];
        })->values()->all();
    }

    /**
     * The VEVENTs of the calendar with their own properties (each name → its values in order), never those
     * of what they hold (an alarm's DESCRIPTION or DURATION is the alarm's).
     *
     * @return list<array<string, list<array{value: string, params: array<string, string>}>>>
     */
    private static function events(string $ics): array
    {
        $text = preg_replace("/\n[ \t]/", '', str_replace(["\r\n", "\r"], "\n", $ics));   // a long line goes on after a space or tab (§3.1)
        $events = [];
        $stack = [];

        foreach (explode("\n", $text) as $line) {
            $line = rtrim($line);
            if (preg_match('/^BEGIN:(\S+)$/i', $line, $begin)) {
                $stack[] = ['name' => strtoupper($begin[1]), 'properties' => []];

                continue;
            }
            if (preg_match('/^END:(\S+)$/i', $line)) {
                $done = array_pop($stack);
                if (($done['name'] ?? null) === 'VEVENT') {
                    $events[] = $done['properties'];
                }

                continue;
            }
            if ($stack === [] || ($property = self::property($line)) === null) {
                continue;
            }
            $stack[array_key_last($stack)]['properties'][$property['name']][] = ['value' => $property['value'], 'params' => $property['params']];
        }

        return $events;
    }

    /** NAME;PARAM=a;PARAM="b:c":value: the value starts at the first colon outside quotes. */
    private static function property(string $line): ?array
    {
        $quoted = false;
        for ($i = 0, $length = strlen($line); $i < $length; $i++) {
            if ($line[$i] === '"') {
                $quoted = ! $quoted;
            } elseif ($line[$i] === ':' && ! $quoted) {
                $parts = str_getcsv(substr($line, 0, $i), ';', '"', '');
                $params = [];
                foreach (array_slice($parts, 1) as $param) {
                    [$key, $value] = array_pad(explode('=', $param, 2), 2, '');
                    $params[strtoupper($key)] = trim($value, '"');
                }

                return ['name' => strtoupper($parts[0]), 'params' => $params, 'value' => substr($line, $i + 1)];
            }
        }

        return null;
    }

    /** @return array<string, string> each VTIMEZONE's TZID → the place it names (X-LIC-LOCATION), when it does */
    private static function zoneNames(string $ics): array
    {
        preg_match_all('/BEGIN:VTIMEZONE(.*?)END:VTIMEZONE/s', str_replace("\r", '', $ics), $blocks);

        return collect($blocks[1])->mapWithKeys(fn (string $block) => preg_match('/^TZID[^:]*:(.+)$/m', $block, $id) && preg_match('/^X-LIC-LOCATION[^:]*:(.+)$/m', $block, $place)
            ? [trim($id[1], " \"\n") => trim($place[1])] : [])->all();
    }

    /** One entry as a session: when, what it says, and why it can't be booked (if it can't). */
    private static function read(array $event, string $timezone, array $zones): array
    {
        $uid = $event['UID'][0]['value'] ?? '';
        $starts = isset($event['DTSTART']) ? self::moment($event['DTSTART'][0], $timezone, $zones) : ['at' => null, 'problem' => 'It has no start time'];
        $ends = match (true) {
            $starts['at'] === null => ['at' => null, 'problem' => null],
            isset($event['DTEND']) => self::moment($event['DTEND'][0], $timezone, $zones),
            isset($event['DURATION']) => self::after($starts['at'], $event['DURATION'][0]['value']),
            default => ['at' => null, 'problem' => 'It has no end time'],
        };
        $problem = $starts['problem'] ?? $ends['problem'] ?? match (true) {
            $ends['at'] !== null && $ends['at']->lessThanOrEqualTo($starts['at']) => 'It ends before it starts',
            default => null,
        };

        return [
            'key' => self::occurrenceKey($uid !== '' ? $uid : hash('sha256', json_encode($event)), isset($event['RECURRENCE-ID']) ? self::moment($event['RECURRENCE-ID'][0], $timezone, $zones)['at'] : null),
            'starts_at' => $starts['at']?->utc(),
            'ends_at' => $ends['at']?->utc(),
            'summary' => self::text($event['SUMMARY'][0]['value'] ?? ''),
            'description' => self::text($event['DESCRIPTION'][0]['value'] ?? ''),
            'is_cancelled' => strtoupper(trim($event['STATUS'][0]['value'] ?? '')) === 'CANCELLED',
            'problem' => $problem,
        ];
    }

    /** An entry's own key: its UID, and for one week of a repeating entry, which week (its original start). */
    private static function occurrenceKey(string $uid, ?CarbonImmutable $week): string
    {
        return $uid.'|'.($week?->utc()->format('Ymd\THis\Z') ?? '');
    }

    /**
     * A DTSTART/DTEND/RECURRENCE-ID: in UTC ("…Z"), in its TZID, or floating (the clinic's zone). A date
     * alone is an all-day entry, and a time the clocks skip doesn't exist: neither is a session to place.
     *
     * @return array{at: ?CarbonImmutable, problem: ?string}
     */
    private static function moment(array $property, string $timezone, array $zones): array
    {
        $value = trim($property['value']);
        if (($property['params']['VALUE'] ?? '') === 'DATE' || preg_match('/^\d{8}$/', $value)) {
            $day = CarbonImmutable::createFromFormat('!Ymd', substr($value, 0, 8), $timezone);

            return ['at' => $day ?: null, 'problem' => 'An all-day entry: no time to book'];
        }
        if (! preg_match('/^\d{8}T\d{6}Z?$/', $value)) {
            return ['at' => null, 'problem' => 'Its time can\'t be read'];
        }
        $zone = match (true) {
            str_ends_with($value, 'Z') => 'UTC',
            isset($property['params']['TZID']) => self::zone($property['params']['TZID'], $zones),
            default => $timezone,
        };
        if ($zone === null) {
            return ['at' => null, 'problem' => "Its time zone (\"{$property['params']['TZID']}\") isn't one this import knows: book it by hand"];
        }
        $at = CarbonImmutable::createFromFormat('Ymd\THis', rtrim($value, 'Z'), $zone);
        if ($at === false || $at->format('Ymd\THis') !== rtrim($value, 'Z')) {
            return ['at' => null, 'problem' => 'Its time doesn\'t exist (the clocks change then)'];
        }

        return ['at' => $at, 'problem' => null];
    }

    /** The IANA zone a TZID means: as written, after a vendor's prefix, an older name, or a Windows/display name. */
    private static function zone(string $tzid, array $zones): ?string
    {
        $parts = explode('/', trim($tzid, '/ "'));
        $candidates = [trim($tzid, ' "'), $zones[trim($tzid, ' "')] ?? null];
        for ($take = min(3, count($parts)); $take >= 1; $take--) {
            $candidates[] = implode('/', array_slice($parts, -$take));   // "/mozilla.org/20070129_1/America/New_York" → "America/New_York"
        }
        foreach (array_filter($candidates) as $candidate) {
            if (preg_match('#^[A-Za-z]+(/[A-Za-z0-9_+-]+){0,2}$#', $candidate) && self::isZone($candidate)) {   // an IANA name, older ones too ("US/Eastern")
                return $candidate;
            }
        }

        // the whole name, not part of a longer one ("Canada Central Standard Time" isn't Central), after a display offset ("(UTC-07:00) ")
        $words = Str::squish(preg_replace('/^\((utc|gmt)[^)]*\)\s*/', '', Str::lower(trim($tzid, ' "'))));
        foreach (self::NAMED_ZONES as $name => $zone) {
            $names = ["{$name} standard time", "{$name} daylight time", "{$name} time", "{$name} time (us & canada)", "({$name})", 'us/'.str_replace(' ', '-', $name)];   // "US/Eastern", where the zone data has no older names
            if (in_array($words, $names, true) || preg_match('/^(utc|gmt)[+-][\d:]+ \('.preg_quote($name, '/').'\)$/', $words)) {
                return $zone;
            }
        }

        return null;
    }

    private static function isZone(string $name): bool
    {
        try {
            return (new DateTimeZone($name))->getName() !== '' && ! in_array(strtoupper($name), ['EST', 'MST', 'HST', 'UTC'], true) || $name === 'UTC';
        } catch (Throwable) {
            return false;
        }
    }

    private static function after(CarbonImmutable $starts, string $duration): array
    {
        try {
            return ['at' => $starts->add(CarbonInterval::make(trim($duration))), 'problem' => null];
        } catch (Throwable) {
            return ['at' => null, 'problem' => 'Its length can\'t be read'];
        }
    }

    /**
     * The sessions of a repeating entry from $from up to $until: daily or weekly (on the days it names, its
     * weeks starting on WKST), every n, for a number of times or until a date (that day included), and on
     * its extra dates (RDATE); the weeks it takes out (EXDATE) left out. Each repeats the wall time of its
     * start in that start's own zone (9 AM stays 9 AM across a clock change; a start written in UTC repeats
     * in UTC, as RFC 5545 says). However long ago it began, its sessions from now on are all there: past
     * weeks are stepped over, not counted against the limit. A pattern beyond that is one session with why.
     *
     * @return list<array<string, mixed>>
     */
    private static function repeats(array $event, array $first, CarbonImmutable $from, CarbonImmutable $until, string $timezone, array $zones): array
    {
        $rule = collect(explode(';', strtoupper($event['RRULE'][0]['value'])))->mapWithKeys(fn (string $part) => [Str::before($part, '=') => Str::after($part, '=')]);
        $unsupported = array_diff($rule->keys()->all(), ['FREQ', 'INTERVAL', 'COUNT', 'UNTIL', 'BYDAY', 'WKST']);
        $byDay = collect(explode(',', (string) $rule->get('BYDAY')))->filter();
        $weekStart = self::WEEKDAYS[$rule->get('WKST', 'MO')] ?? null;
        if (! in_array($rule->get('FREQ'), ['DAILY', 'WEEKLY'], true) || $unsupported !== [] || $weekStart === null || $byDay->contains(fn (string $day) => ! isset(self::WEEKDAYS[$day]))) {
            return [[...$first, 'problem' => 'It repeats in a way this import can\'t read ('.$event['RRULE'][0]['value'].'): book it as a series by hand']];
        }

        $start = $event['DTSTART'][0];
        $zone = match (true) {   // the entry's own zone: its wall time is what repeats
            str_ends_with(trim($start['value']), 'Z') => 'UTC',
            isset($start['params']['TZID']) => self::zone($start['params']['TZID'], $zones),
            default => $timezone,
        };
        $local = $first['starts_at']->setTimezone($zone);
        $length = $first['starts_at']->diffInSeconds($first['ends_at'], true);
        $uid = Str::before($first['key'], '|');
        $session = fn (CarbonImmutable $at) => [...$first, 'key' => self::occurrenceKey($uid, $at), 'starts_at' => $at->utc(), 'ends_at' => $at->addSeconds($length)->utc()];
        $isAhead = fn (CarbonImmutable $at) => $at->addSeconds($length)->greaterThan($from) && $at->lessThanOrEqualTo($until);

        $every = max(1, (int) $rule->get('INTERVAL', 1));
        $count = $rule->has('COUNT') ? (int) $rule->get('COUNT') : null;
        $last = $until;
        if ($rule->has('UNTIL')) {
            $ends = self::moment(['value' => $rule->get('UNTIL'), 'params' => []], $zone, $zones)['at'];
            $last = strlen($rule->get('UNTIL')) === 8 ? $ends?->endOfDay() : $ends;   // a date: through that day
            $last ??= $until;
        }
        $skipped = collect($event['EXDATE'] ?? [])->flatMap(fn (array $exdate) => collect(explode(',', $exdate['value']))
            ->map(fn (string $value) => self::moment(['value' => $value, 'params' => $exdate['params']], $zone, $zones)['at']?->utc()->format('Ymd\THis\Z')))->filter()->all();
        $isDaily = $rule->get('FREQ') === 'DAILY';
        // each day's place in a week that starts on WKST (an every-other-week Tue/Sun series depends on it)
        $offset = fn (int $isoDay) => ($isoDay - $weekStart + 7) % 7;
        $days = ($byDay->isEmpty() ? collect([$local->dayOfWeekIso]) : $byDay->map(fn (string $day) => self::WEEKDAYS[$day]))->map($offset)->unique()->sort()->values()->all();
        $firstWeek = $local->subDays($offset($local->dayOfWeekIso))->startOfDay();

        // with no count, the periods before $from are stepped over at once (a weekly session since 2019 is still weekly now)
        $step = 0;
        if ($count === null && $from->greaterThan($local)) {
            $periods = $isDaily ? (int) $local->startOfDay()->diffInDays($from->setTimezone($zone)->startOfDay()) : (int) floor($firstWeek->diffInDays($from->setTimezone($zone)->startOfDay()) / 7);
            $step = max(0, intdiv($periods, $every) - 1);
        }

        $sessions = [];
        $made = 0;
        for ($steps = 0; $steps < self::MOST_STEPS && count($sessions) < self::MOST_REPEATS; $step++, $steps++) {
            $period = $isDaily ? [$local->addDays($step * $every)] : array_map(fn (int $day) => $firstWeek->addWeeks($step * $every)->addDays($day)->setTimeFrom($local), $days);
            foreach ($period as $at) {
                if ($at->lessThan($local)) {
                    continue;   // a day of the first week before the entry starts
                }
                if ($at->greaterThan($last) || $at->greaterThan($until) || ($count !== null && $made >= $count)) {
                    break 2;
                }
                $made++;
                if ($isAhead($at) && ! in_array($at->utc()->format('Ymd\THis\Z'), $skipped, true)) {
                    $sessions[] = $session($at);
                }
            }
        }

        // its extra dates, each a session of its own
        foreach ($event['RDATE'] ?? [] as $rdate) {
            foreach (explode(',', $rdate['value']) as $value) {
                $extra = ($rdate['params']['VALUE'] ?? '') === 'PERIOD' ? null : self::moment(['value' => $value, 'params' => $rdate['params']], $zone, $zones);   // a period: not read
                if ($extra === null || $extra['problem'] !== null) {
                    $sessions[] = [...$first, 'key' => self::occurrenceKey($uid, null).'rdate:'.$value, 'starts_at' => null, 'ends_at' => null, 'problem' => 'It has an extra date this import can\'t read ('.$value.'): book it by hand'];
                } elseif ($isAhead($extra['at']) && ! in_array($extra['at']->utc()->format('Ymd\THis\Z'), $skipped, true)) {
                    $sessions[] = $session($extra['at']);
                }
            }
        }

        return $sessions;
    }

    /** Text as written, its escapes undone (\n, \, \; \\). */
    private static function text(string $value): string
    {
        return trim(strtr($value, ['\\n' => "\n", '\\N' => "\n", '\\,' => ',', '\\;' => ';', '\\\\' => '\\']));
    }
}
