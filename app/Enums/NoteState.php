<?php

namespace App\Enums;

use App\Contracts\HasBadge;
use App\Models\Appointment;
use Carbon\CarbonInterface;

/**
 * Where a session's progress note stands, as a row of sessions says it (a client's chart, a couple's
 * page): signed, a draft, or due (a held session from the clinic's notes_from date with none signed,
 * as Appointment::needsNote counts them). Sessions that need none (cancelled, missed, ahead) have none.
 */
enum NoteState: string implements HasBadge
{
    case Signed = 'signed';
    case Draft = 'draft';
    case Due = 'due';

    /** The session's (its `note` loaded), or null when it needs none. */
    public static function of(Appointment $session, CarbonInterface $notesFrom): ?self
    {
        return match (true) {
            $session->note?->signed_at !== null => self::Signed,
            $session->note !== null => self::Draft,
            in_array($session->status, Appointment::HELD, true) && $session->starts_at->isPast() && $session->starts_at->gte($notesFrom) => self::Due,
            default => null,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Signed => 'Note signed',
            self::Draft => 'Note in draft',
            self::Due => 'Note due',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Signed => 'success',
            self::Draft => 'info',
            self::Due => 'warning',
        };
    }
}
