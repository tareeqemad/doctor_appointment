<?php

namespace App\Enums;

/** Where a consent was recorded. */
enum ConsentSource: string
{
    case Staff = 'staff';
    case Agent = 'agent';
    case PatientLink = 'patient_link';
    case SmsReply = 'sms_reply';
    case Import = 'import';
    case Portal = 'portal';

    public function label(): string
    {
        return match ($this) {
            self::Staff => 'staff',
            self::Agent => 'Pulse, on a call',
            self::PatientLink => 'online',
            self::SmsReply => 'by text',
            self::Import => 'import',
            self::Portal => 'the client portal',
        };
    }
}
