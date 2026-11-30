<?php

namespace App\Enums;

/** How soon a visit is needed. */
enum Urgency: string
{
    case Routine = 'routine';
    case Soon = 'soon';
    case SameDay = 'same_day';
}
