<?php

namespace App\Enums;

enum OfferResponse: string
{
    case Accepted = 'accepted';
    case Declined = 'declined';
    case Expired = 'expired';
}
