<?php

namespace App\Enums;

use App\Contracts\HasBadge;

enum AuditAction: string implements HasBadge
{
    case View = 'view';
    case Search = 'search';
    case Create = 'create';
    case Update = 'update';
    case Delete = 'delete';
    case Export = 'export';
    case Login = 'login';
    case LoginFailed = 'login_failed';
    case Logout = 'logout';
    case SessionLocked = 'session_locked';
    case SessionUnlocked = 'session_unlocked';
    case Lockout = 'lockout';
    case MfaEnabled = 'mfa_enabled';
    case MfaDisabled = 'mfa_disabled';
    case MfaFailed = 'mfa_failed';
    case RecoveryCodeUsed = 'recovery_code_used';

    /** @return list<self> what the platform's Security page follows: sign-ins and two-step verification */
    public static function security(): array
    {
        return [self::Login, self::LoginFailed, self::Lockout, self::MfaEnabled, self::MfaDisabled, self::MfaFailed, self::RecoveryCodeUsed];
    }

    public function label(): string
    {
        return match ($this) {
            self::View => 'Viewed',
            self::Search => 'Searched',
            self::Create => 'Created',
            self::Update => 'Changed',
            self::Delete => 'Deleted',
            self::Export => 'Exported',
            self::Login => 'Signed in',
            self::LoginFailed => 'Wrong password',
            self::Logout => 'Signed out',
            self::SessionLocked => 'Screen locked',
            self::SessionUnlocked => 'Screen unlocked',
            self::Lockout => 'Locked out',
            self::MfaEnabled => 'Two-step verification on',
            self::MfaDisabled => 'Two-step verification off',
            self::MfaFailed => 'Wrong two-step code',
            self::RecoveryCodeUsed => 'Used a recovery code',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Lockout, self::MfaDisabled => 'danger',
            self::LoginFailed, self::MfaFailed, self::RecoveryCodeUsed => 'warning',
            self::Login, self::MfaEnabled => 'success',
            default => 'secondary',
        };
    }
}
