<?php

namespace App\Enums;

/** Whose details a superbill prints for a pre-licensed clinician's sessions: theirs, their supervisor's, or both. */
enum SuperbillShows: string
{
    case Self = 'self';
    case Supervisor = 'supervisor';
    case Both = 'both';

    public function label(): string
    {
        return match ($this) {
            self::Self => 'This provider',
            self::Supervisor => 'Their supervisor',
            self::Both => 'Both',
        };
    }
}
