<?php

namespace App\Support\Imports;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterval;
use DateTimeZone;
use Throwable;

/**
 * Reads an iCalendar file (.ics, RFC 5545), as a practice system's calendar feed sends it: its events
 * with when they start and end (in their own time zone, or UTC), what they say, and whether they
 * were cancelled. Only what a booked session needs; anything it can't place in time is left out.
 */
final class IcsCalendar
{
    /**
     * @return list<array{uid: string, starts_at: CarbonImmutable, ends_at: CarbonImmutable, summary: string, description: string, location: string, is_cancelled: bool, repeats: bool}>
     */
    public static function events(string $ics, string $timezone): array
    {
        // a long line goes on on the next one, after a space or tab (RFC 5545 §3.1)
        $lines = explode("\n", preg_replace("/\r?\n[ \t]/", '', str_replace("\r\n", "\n", $ics)));
        $events = [];
        $event = null;

        foreach ($lines as $line) {
            $line = rtrim($line, "\r");
            if ($line === 'BEGIN:VEVENT') {
                $event = [];

                continue;
            }
            if ($line === 'END:VEVENT') {
                if (($read = self::event($event ?? [], $timezone)) !== null) {
                    $events[] = $read;
                }
                $event = null;

                continue;
            }
            if ($event === null || ! str_contains($line, ':')) {
                continue;
            }
            [$name, $value] = explode(':', $line, 2);
            [$property, $params] = array_pad(explode(';', $name, 2), 2, '');
            $event[strtoupper($property)] ??= ['value' => $value, 'params' => self::params($params)];   // the first of a property counts
        }

        return $events;
    }

    /** @param  array<string, array{value: string, params: array<string, string>}>  $event */
    private static function event(array $event, string $timezone): ?array
    {
        if (! isset($event['DTSTART'])) {
            return null;
        }
        $starts = self::moment($event['DTSTART'], $timezone);
        $ends = isset($event['DTEND']) ? self::moment($event['DTEND'], $timezone) : self::after($starts, $event['DURATION']['value'] ?? null);
        if ($starts === null || $ends === null || $ends->lessThanOrEqualTo($starts)) {
            return null;   // an all-day entry or a time it can't read: no session to place
        }

        return [
            'uid' => $event['UID']['value'] ?? hash('sha256', $starts->toIso8601String().($event['SUMMARY']['value'] ?? '')),
            'starts_at' => $starts->utc(),
            'ends_at' => $ends->utc(),
            'summary' => self::text($event['SUMMARY']['value'] ?? ''),
            'description' => self::text($event['DESCRIPTION']['value'] ?? ''),
            'location' => self::text($event['LOCATION']['value'] ?? ''),
            'is_cancelled' => strtoupper($event['STATUS']['value'] ?? '') === 'CANCELLED',
            'repeats' => isset($event['RRULE']),
        ];
    }

    /** A date-time: in UTC ("…Z"), in its TZID, or floating (read in the clinic's time zone). A date alone is no time. */
    private static function moment(array $property, string $timezone): ?CarbonImmutable
    {
        $value = $property['value'];
        if (! preg_match('/^\d{8}T\d{6}Z?$/', $value)) {
            return null;
        }
        $zone = str_ends_with($value, 'Z') ? 'UTC' : self::zone($property['params']['TZID'] ?? null, $timezone);

        try {
            return CarbonImmutable::createFromFormat('Ymd\THis', rtrim($value, 'Z'), $zone);
        } catch (Throwable) {
            return null;
        }
    }

    /** A TZID a system wrote: an IANA name ("America/Denver"), maybe quoted or with a prefix; else the clinic's. */
    private static function zone(?string $tzid, string $fallback): string
    {
        $tzid = trim((string) $tzid, '"');
        foreach ([$tzid, preg_replace('#^.*?([A-Za-z]+/[A-Za-z_]+(?:/[A-Za-z_]+)?)$#', '$1', $tzid)] as $candidate) {
            if ($candidate !== '' && in_array($candidate, DateTimeZone::listIdentifiers(), true)) {
                return $candidate;
            }
        }

        return $fallback;
    }

    private static function after(?CarbonImmutable $starts, ?string $duration): ?CarbonImmutable
    {
        if ($starts === null || $duration === null) {
            return null;
        }
        try {
            return $starts->add(CarbonInterval::make($duration));
        } catch (Throwable) {
            return null;
        }
    }

    /** @return array<string, string> */
    private static function params(string $params): array
    {
        $read = [];
        foreach (array_filter(explode(';', $params)) as $param) {
            [$key, $value] = array_pad(explode('=', $param, 2), 2, '');
            $read[strtoupper($key)] = $value;
        }

        return $read;
    }

    /** Text as written, its escapes undone (\n, \, \; \\). */
    private static function text(string $value): string
    {
        return trim(strtr($value, ['\\n' => "\n", '\\N' => "\n", '\\,' => ',', '\\;' => ';', '\\\\' => '\\']));
    }
}
