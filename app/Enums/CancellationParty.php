<?php

namespace App\Enums;

/** Which side cancelled an appointment (matters for late-cancellation reports). */
enum CancellationParty: string
{
    case Patient = 'patient';
    case Clinic = 'clinic';
}
