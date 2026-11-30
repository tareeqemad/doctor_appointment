<?php

namespace App\Enums;

/** Who wrote a patient message. */
enum MessageAuthor: string
{
    case Patient = 'patient';
    case Staff = 'staff';
    case Agent = 'agent';
    case System = 'system';
}
