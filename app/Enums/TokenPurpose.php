<?php

namespace App\Enums;

/** What a patient link opens. */
enum TokenPurpose: string
{
    case AppointmentAction = 'appointment_action';
    case Intake = 'intake';
    case CheckIn = 'check_in';
    case FollowUpBooking = 'follow_up_booking';
}
