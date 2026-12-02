<?php

namespace App\Enums;

use App\Contracts\HasBadge;

/**
 * How a clinic is doing, for the platform console: the first that holds, in this order. An import
 * that stopped or hangs needs someone now; a clinic still setting up may need a hand; one nobody
 * has signed in to for a week may be slipping away.
 */
enum ClinicHealth: string implements HasBadge
{
    case NeedsHelp = 'needs_help';
    case SettingUp = 'setting_up';
    case Quiet = 'quiet';
    case Active = 'active';

    /** Nobody signed in for this many days: quiet. */
    public const QUIET_AFTER_DAYS = 7;

    public static function of(bool $hasStuckImport, bool $isSetUp, ?\DateTimeInterface $lastSignIn): self
    {
        return match (true) {
            $hasStuckImport => self::NeedsHelp,
            ! $isSetUp => self::SettingUp,
            $lastSignIn === null || $lastSignIn < now()->subDays(self::QUIET_AFTER_DAYS) => self::Quiet,
            default => self::Active,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::NeedsHelp => 'Needs help',
            self::SettingUp => 'Setting up',
            self::Quiet => 'Quiet',
            self::Active => 'Active',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::NeedsHelp => 'danger',
            self::SettingUp => 'info',
            self::Quiet => 'warning',
            self::Active => 'success',
        };
    }
}
