<?php

namespace App\Enums;

/** How an appointment type may be booked. */
enum AllowedVisitMode: string
{
    case InPerson = 'in_person';
    case Telehealth = 'telehealth';
    case Either = 'either';
}
