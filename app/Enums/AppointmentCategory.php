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
    case NonPatient = 'non_patient';
}
