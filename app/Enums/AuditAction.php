<?php

namespace App\Enums;

enum AuditAction: string
{
    case View = 'view';
    case Search = 'search';
    case Create = 'create';
    case Update = 'update';
    case Delete = 'delete';
    case Export = 'export';
    case Login = 'login';
    case LoginFailed = 'login_failed';
    case Lockout = 'lockout';
    case MfaEnabled = 'mfa_enabled';
    case MfaDisabled = 'mfa_disabled';
    case MfaFailed = 'mfa_failed';
    case RecoveryCodeUsed = 'recovery_code_used';
}
