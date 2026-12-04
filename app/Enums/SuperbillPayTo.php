<?php

namespace App\Enums;

/** Who a superbill tells the insurer to pay: the practice, the provider, or no one printed (it goes to the client). */
enum SuperbillPayTo: string
{
    case Practice = 'practice';
    case Provider = 'provider';
    case None = 'none';

    public function label(): string
    {
        return match ($this) {
            self::Practice => 'The practice',
            self::Provider => 'The provider',
            self::None => 'Not printed',
        };
    }
}
