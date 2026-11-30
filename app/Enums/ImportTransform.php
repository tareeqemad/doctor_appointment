<?php

namespace App\Enums;

/** How an imported column is cleaned up. */
enum ImportTransform: string
{
    case DateMdy = 'date_mdy';
    case PhoneE164 = 'phone_e164';
    case Upper = 'upper';
    case SplitName = 'split_name';
}
