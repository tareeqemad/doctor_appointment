<?php

namespace App\Enums;

/** Kind of appointment type; schedule blocks are reserved by category. */
enum AppointmentCategory: string
{
    case NewPatient = 'new_patient';
    case FollowUp = 'follow_up';
    case Procedure = 'procedure';
    case Annual = 'annual';
    case SameDay = 'same_day';

    public function label(): string
    {
        return match ($this) {
            self::NewPatient => 'New patient',
            self::FollowUp => 'Follow-up',
            self::Procedure => 'Procedure',
            self::Annual => 'Annual / wellness',
            self::SameDay => 'Same day / sick',
        };
    }
}
