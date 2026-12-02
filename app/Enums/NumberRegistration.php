<?php

namespace App\Enums;

use App\Contracts\HasBadge;

/** Whether a clinic number may text US clients as a business (A2P 10DLC), as Twilio last said. Unregistered numbers are blocked by carriers. */
enum NumberRegistration: string implements HasBadge
{
    case Registered = 'registered';
    case Pending = 'pending';
    case NotRegistered = 'not_registered';
    case Failed = 'failed';

    /** A toll-free number is verified another way (toll-free verification): not checked here. */
    case TollFree = 'toll_free';

    public function label(): string
    {
        return match ($this) {
            self::Registered => 'Registered',
            self::Pending => 'Registration pending',
            self::NotRegistered => 'Not registered',
            self::Failed => 'Registration failed',
            self::TollFree => 'Toll-free',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Registered => 'success',
            self::Pending => 'info',
            self::NotRegistered, self::Failed => 'danger',
            self::TollFree => 'secondary',
        };
    }

    /** What to do about it, for the clinic; null: nothing. */
    public function advice(): ?string
    {
        return match ($this) {
            self::NotRegistered => 'US carriers block texts from numbers not registered for business texting. Register it in Twilio (A2P 10DLC).',
            self::Failed => 'Twilio turned down the registration. Twilio Console shows why and how to fix it.',
            self::Pending => 'Carriers are reviewing it: this can take a few days. Texts may be filtered until then.',
            self::TollFree => 'Toll-free numbers need toll-free verification in Twilio.',
            self::Registered => null,
        };
    }
}
