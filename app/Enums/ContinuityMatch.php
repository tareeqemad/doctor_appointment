<?php

namespace App\Enums;

/** How the booked provider relates to the patient's own provider. */
enum ContinuityMatch: string
{
    case OwnPcp = 'own_pcp';
    case CareTeam = 'care_team';
    case Other = 'other';
}
