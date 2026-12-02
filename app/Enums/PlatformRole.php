<?php

namespace App\Enums;

/** Staff of the company that runs the platform (not clinic staff). None of them can open patient data. */
enum PlatformRole: string
{
    case Owner = 'owner';       // everything, including plans and platform staff
    case Billing = 'billing';   // subscriptions and plans
    case Support = 'support';   // clinics: create, suspend, help their staff; system health

    public function allows(PlatformAbility $ability): bool
    {
        return match ($this) {
            self::Owner => true,
            self::Billing => $ability === PlatformAbility::Billing,
            self::Support => $ability === PlatformAbility::Support,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Owner',
            self::Billing => 'Billing',
            self::Support => 'Support',
        };
    }
}
