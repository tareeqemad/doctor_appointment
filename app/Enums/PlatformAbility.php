<?php

namespace App\Enums;

/**
 * What platform staff may do beyond looking (every one of them sees the overview and the clinics):
 * each a Gate ('platform.billing' …) that guards its routes and its menu item.
 */
enum PlatformAbility: string
{
    /** Plans, prices and each clinic's subscription. */
    case Billing = 'platform.billing';

    /** Sign clinics up, suspend them, help their staff, keep the system running. */
    case Support = 'platform.support';

    /** Sign-ins, lockouts and two-step verification across the platform. */
    case Security = 'platform.security';

    /** The words every clinic's messages to clients start from (owner only: they reach every clinic at once). */
    case Messages = 'platform.messages';
}
