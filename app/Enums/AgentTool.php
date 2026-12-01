<?php

namespace App\Enums;

use App\Services\Pulse\Tools;

/** Tools the AI agent can call on our API (POST /api/v1/agent/conversations/{id}/tools/{tool}); each is one class. */
enum AgentTool: string
{
    case ClinicInfo = 'clinic_info';
    case FindPatient = 'find_patient';
    case VerifyIdentity = 'verify_identity';
    case SendCode = 'send_code';
    case CheckCode = 'check_code';
    case ListVisits = 'list_visits';
    case FindSlots = 'find_slots';
    case HoldSlot = 'hold_slot';
    case ConfirmHold = 'confirm_hold';
    case Book = 'book';
    case Cancel = 'cancel';
    case Reschedule = 'reschedule';
    case Handoff = 'handoff';

    public function tool(): Tools\Tool
    {
        return app(match ($this) {
            self::ClinicInfo => Tools\ClinicInfo::class,
            self::FindPatient => Tools\FindPatient::class,
            self::VerifyIdentity => Tools\VerifyIdentity::class,
            self::SendCode => Tools\SendCode::class,
            self::CheckCode => Tools\CheckCode::class,
            self::ListVisits => Tools\ListVisits::class,
            self::FindSlots => Tools\FindSlots::class,
            self::HoldSlot => Tools\HoldSlot::class,
            self::ConfirmHold => Tools\ConfirmHold::class,
            self::Book => Tools\Book::class,
            self::Cancel => Tools\Cancel::class,
            self::Reschedule => Tools\Reschedule::class,
            self::Handoff => Tools\Handoff::class,
        });
    }
}
