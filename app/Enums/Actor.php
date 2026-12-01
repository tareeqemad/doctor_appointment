<?php

namespace App\Enums;

/** Who did something: staff in the app, the AI agent, the patient through a link, or the system (jobs, imports). */
enum Actor: string
{
    case Staff = 'staff';
    case Agent = 'agent';
    case PatientLink = 'patient_link';
    case System = 'system';

    /** Who booked or changed a visit, as staff read it. */
    public function label(): string
    {
        return match ($this) {
            self::Staff => 'Staff',
            self::Agent => 'Pulse',
            self::PatientLink => 'Patient online',
            self::System => 'Import',
        };
    }
}
