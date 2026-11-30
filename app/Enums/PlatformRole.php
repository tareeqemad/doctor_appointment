<?php

namespace App\Enums;

/** Staff of the company that runs the platform (not clinic staff). None of them can open patient data. */
enum PlatformRole: string
{
    case Owner = 'owner';       // everything, including plans and platform staff
    case Billing = 'billing';   // subscriptions and plans
    case Support = 'support';   // clinics: view, create, suspend

    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Owner',
            self::Billing => 'Billing',
            self::Support => 'Support',
        };
    }
}
