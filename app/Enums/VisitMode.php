<?php

namespace App\Enums;

/** In person or by video. */
enum VisitMode: string
{
    case InPerson = 'in_person';
    case Telehealth = 'telehealth';
    case Either = 'either';
}
