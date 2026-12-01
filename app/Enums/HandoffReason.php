<?php

namespace App\Enums;

enum HandoffReason: string
{
    case RedFlag = 'red_flag';
    case NeverAutomate = 'never_automate';
    case PatientRequest = 'patient_request';
    case IdentityFailed = 'identity_failed';
    case NeedsApproval = 'needs_approval';
    case ToolError = 'tool_error';

    public function label(): string
    {
        return match ($this) {
            self::RedFlag => 'Crisis',
            self::NeverAutomate => 'Needs a person',
            self::PatientRequest => 'Asked for a person',
            self::IdentityFailed => "Couldn't verify the caller",
            self::NeedsApproval => 'Needs approval',
            self::ToolError => 'Pulse hit a problem',
        };
    }
}
