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
}
