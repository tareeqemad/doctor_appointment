<?php

namespace App\Enums;

enum VerificationMethod: string
{
    case NameAndDob = 'name_and_dob';
    case SmsCode = 'sms_code';
    case Staff = 'staff';
}
