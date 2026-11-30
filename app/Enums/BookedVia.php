<?php

namespace App\Enums;

/** Who booked an appointment. */
enum BookedVia: string
{
    case Staff = 'staff';
    case AgentVoice = 'agent_voice';
    case AgentSms = 'agent_sms';
    case AgentWeb = 'agent_web';
    case PatientLink = 'patient_link';
    case Import = 'import';
}
