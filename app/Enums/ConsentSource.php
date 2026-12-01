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
}
