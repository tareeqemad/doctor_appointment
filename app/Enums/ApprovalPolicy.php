<?php

namespace App\Enums;

/** Which bookings of a visit type, made by Pulse or online, wait for the clinic's approval (staff bookings never do). */
enum ApprovalPolicy: string
{
    case Never = 'never';
    case NewPatients = 'new_patients';
    case Always = 'always';

    public function label(): string
    {
        return match ($this) {
            self::Never => 'No approval',
            self::NewPatients => 'New patients only',
            self::Always => 'Every booking',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Never => 'Booked visits are confirmed at once.',
            self::NewPatients => 'Someone the clinic has seen before, confirmed on the call, is booked at once; anyone else waits for approval.',
            self::Always => 'Every visit Pulse or the booking page books waits for approval.',
        };
    }
}
