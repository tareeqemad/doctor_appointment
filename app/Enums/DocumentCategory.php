<?php

namespace App\Enums;

enum DocumentCategory: string
{
    case LegacyRecord = 'legacy_record';
    case InsuranceCard = 'insurance_card';
    case PhotoId = 'photo_id';
    case ConsentForm = 'consent_form';
    case LabResult = 'lab_result';
    case ReferralLetter = 'referral_letter';
}
