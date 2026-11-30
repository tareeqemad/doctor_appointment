<?php

namespace App\Enums;

/** Which kind of value an import value mapping translates. */
enum ImportField: string
{
    case Provider = 'provider';
    case AppointmentType = 'appointment_type';
    case Payer = 'payer';
    case Status = 'status';
    case Location = 'location';
}
