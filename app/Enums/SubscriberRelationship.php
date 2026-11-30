<?php

namespace App\Enums;

/** The patient's relationship to the policy holder (X12 style). */
enum SubscriberRelationship: string
{
    case Self = 'self';
    case Spouse = 'spouse';
    case Child = 'child';
    case Other = 'other';
}
