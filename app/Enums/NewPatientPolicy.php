<?php

namespace App\Enums;

/** Which new patients a provider accepts. */
enum NewPatientPolicy: string
{
    case Anyone = 'anyone';
    case ReferralOnly = 'referral_only';
    case ExistingFamily = 'existing_family';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Anyone => 'Accepting new patients',
            self::ReferralOnly => 'By referral only',
            self::ExistingFamily => 'Family of current patients only',
            self::Closed => 'Not accepting new patients',
        };
    }
}
