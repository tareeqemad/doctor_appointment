<?php

namespace App\Enums;

enum ConsentPurpose: string
{
    case Appointment = 'appointment';
    case Care = 'care';
    case Billing = 'billing';
    case Marketing = 'marketing';
}
