<?php

namespace App\Enums;

/** Where a follow-up request came from. */
enum FollowUpSource: string
{
    case Checkout = 'checkout';
    case Protocol = 'protocol';
    case Manual = 'manual';
    case NoShow = 'no_show';
    case ClinicCancellation = 'clinic_cancellation';
}
