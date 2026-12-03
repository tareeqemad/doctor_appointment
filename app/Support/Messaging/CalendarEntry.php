<?php

namespace App\Support\Messaging;

use App\Enums\AppointmentStatus;
use App\Enums\MessagePrivacy;
use App\Enums\VisitMode;
use App\Models\Appointment;
use App\Models\OrganizationSettings;

/**
 * A session as a calendar entry (.ics, RFC 5545), for an email to carry: the client's calendar adds it,
 * moves it when the session moves (the same UID, a higher SEQUENCE) and takes it out when it is called
 * off (METHOD:CANCEL). Built from the session as it is when the email goes out, saying no more than
 * the client's MessagePrivacy allows (discreet: "Appointment", and nowhere); nothing clinical, ever.
 */
final class CalendarEntry
{
    public static function for(Appointment $session, MessagePrivacy $privacy = MessagePrivacy::Discreet): string
    {
        $session->loadMissing('provider', 'location');
        $settings = OrganizationSettings::for($session->organization_id);
        $isOff = ! in_array($session->status, AppointmentStatus::stillToCome(), true);
        // a shared or synced calendar shows it to others: no more than the client's messages say
        [$summary, $where] = match ($privacy) {
            MessagePrivacy::Discreet => ['Appointment'.($settings->message_name ? " · {$settings->message_name}" : ''), ''],
            MessagePrivacy::Standard => [clinic_words(':Visit with ').$settings->messageName(), self::place($session, withVideoLink: false)],
            MessagePrivacy::Detailed => [clinic_words(':Visit with ').$session->provider->full_name, self::place($session, withVideoLink: true)],
        };
        $utc = fn ($moment) => $moment->copy()->utc()->format('Ymd\THis\Z');

        $lines = [
            'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Vistora//Sessions//EN', 'CALSCALE:GREGORIAN', 'METHOD:'.($isOff ? 'CANCEL' : 'PUBLISH'),
            'BEGIN:VEVENT',
            'UID:'.self::firstOf($session)->ulid.'@vistora',   // a session moved is the one first booked: its calendar entry moves
            'SEQUENCE:'.$session->updated_at->getTimestamp(),   // later changes count higher: the calendar keeps the newest
            'DTSTAMP:'.$utc(now()),
            'DTSTART:'.$utc($session->starts_at),
            'DTEND:'.$utc($session->ends_at),
            'SUMMARY:'.self::escape($summary),
            ...($where !== '' ? ['LOCATION:'.self::escape($where)] : []),
            'STATUS:'.($isOff ? 'CANCELLED' : 'CONFIRMED'),
            'END:VEVENT',
            'END:VCALENDAR',
        ];

        return implode("\r\n", array_map(self::fold(...), $lines))."\r\n";
    }

    /** Where it happens: the video room (its link only when the client's messages carry it), or the address. */
    private static function place(Appointment $session, bool $withVideoLink): string
    {
        return $session->visit_mode === VisitMode::Telehealth
            ? ($withVideoLink && $session->provider->telehealth_url ? $session->provider->telehealth_url : 'Video')
            : collect([$session->location->address_line1, $session->location->city, $session->location->state])->filter()->implode(', ');
    }

    /** The session this one was first booked as, before any moves (rescheduled_from, followed back). */
    private static function firstOf(Appointment $session): Appointment
    {
        for ($moves = 0; $session->rescheduled_from_appointment_id !== null && $moves < 100; $moves++) {
            $before = Appointment::withTrashed()->find($session->rescheduled_from_appointment_id);
            if ($before === null) {
                break;
            }
            $session = $before;
        }

        return $session;
    }

    /** Text as a calendar writes it: backslash, comma, semicolon and line breaks escaped. */
    private static function escape(string $text): string
    {
        return str_replace(['\\', ',', ';', "\r\n", "\n"], ['\\\\', '\\,', '\;', '\\n', '\\n'], $text);
    }

    /** A line longer than 75 octets goes on after a line break and a space (§3.1). */
    private static function fold(string $line): string
    {
        $folded = [];
        while (strlen($line) > 75) {
            $cut = 75;
            while ($cut > 1 && (ord($line[$cut]) & 0xC0) === 0x80) {
                $cut--;   // never inside a character
            }
            $folded[] = substr($line, 0, $cut);
            $line = ' '.substr($line, $cut);
        }
        $folded[] = $line;

        return implode("\r\n", $folded);
    }
}
