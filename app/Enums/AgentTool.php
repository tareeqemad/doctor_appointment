<?php

namespace App\Enums;

/** Tools the AI agent can call on our API. */
enum AgentTool: string
{
    case ClinicInfo = 'clinic_info';
    case ListVisits = 'list_visits';
    case FindSlots = 'find_slots';
    case HoldSlot = 'hold_slot';
    case Book = 'book';
    case Cancel = 'cancel';
    case Reschedule = 'reschedule';
    case FindPatient = 'find_patient';
    case VerifyIdentity = 'verify_identity';
    case Handoff = 'handoff';
}
