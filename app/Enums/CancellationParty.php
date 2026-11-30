<?php

namespace App\Enums;

/** Who cancelled an appointment. */
enum CancellationParty: string
{
    case Patient = 'patient';
    case Clinic = 'clinic';
}
