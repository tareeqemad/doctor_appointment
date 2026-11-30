<?php

namespace App\Enums;

/** Which new patients a provider accepts. */
enum NewPatientPolicy: string
{
    case Anyone = 'anyone';
    case ReferralOnly = 'referral_only';
    case ExistingFamily = 'existing_family';
    case Closed = 'closed';
}
