<?php

namespace App\Enums;

/** Whose account opens the chart: the client themself, or (later) a parent for a client under 18. */
enum GrantRelationship: string
{
    case Self = 'self';
    case Guardian = 'guardian';
}
