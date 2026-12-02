<?php

namespace App\Support\Messaging;

use App\Models\Patient;
use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * A moment as a client reads it: in their own time zone (from their address), with the zone named when
 * it isn't the clinic's ("Wed, Mar 3 at 10:00 AM PST"), so a client in another state never comes an
 * hour off. Without an address, the clinic's time. Never "today" or "tomorrow": a message can wait
 * overnight for the clinic's hours, and would arrive saying the wrong day.
 */
final class ClientTime
{
    public static function zone(Patient $client, string $clinicZone): string
    {
        return $client->timezone() ?? $clinicZone;
    }

    public static function say(DateTimeInterface $moment, Patient $client, string $clinicZone, string $format = 'D, M j \a\t g:i A'): string
    {
        $zone = self::zone($client, $clinicZone);
        $local = CarbonImmutable::instance($moment)->setTimezone($zone);
        $differs = $local->format('T') !== CarbonImmutable::instance($moment)->setTimezone($clinicZone)->format('T');

        return $local->format($format).($differs && str_contains($format, 'g') ? ' '.$local->format('T') : '');
    }
}
