<?php

namespace App\Enums;

/** Who said a line of an agent conversation. */
enum MessageRole: string
{
    case Patient = 'patient';
    case Agent = 'agent';
    case Staff = 'staff';
    case System = 'system';
}
