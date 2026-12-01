<?php

namespace App\Enums;

/** Why a visit was approved by the clinic's rules instead of a person (appointments.auto_approved_because). */
enum AutoApprovalReason: string
{
    case ReturningPatient = 'returning_patient';
    case NoAnswerInTime = 'no_answer_in_time';

    public function label(): string
    {
        return match ($this) {
            self::ReturningPatient => 'Returning patient, confirmed on the call',
            self::NoAnswerInTime => 'No one answered in time',
        };
    }
}
