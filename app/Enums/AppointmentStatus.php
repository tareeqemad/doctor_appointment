<?php

namespace App\Enums;

use App\Contracts\HasBadge;

/**
 * Lifecycle of an appointment.
 *
 * requested ─┐
 * pending ────┴─► confirmed ──► checked_in ──► completed
 *    │                │
 *    └► expired       └► cancelled / no_show
 */
enum AppointmentStatus: string implements HasBadge
{
    case Requested = 'requested';   // booked by the agent, waiting for staff approval
    case Pending = 'pending';       // held by the AI agent, awaiting patient confirmation
    case Confirmed = 'confirmed';
    case CheckedIn = 'checked_in';  // patient arrived, in the waiting room
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case NoShow = 'no_show';
    case Expired = 'expired';       // a pending hold never confirmed, or a request no one answered before the visit started

    public function label(): string
    {
        return match ($this) {
            self::Requested => 'Requested',
            self::Pending => 'Pending',
            self::Confirmed => 'Confirmed',
            self::CheckedIn => 'Checked in',
            self::Completed => 'Completed',
            self::Cancelled => 'Cancelled',
            self::NoShow => 'No-show',
            self::Expired => 'Expired',
        };
    }

    /** Bootstrap contextual colour used for badges. */
    public function color(): string
    {
        return match ($this) {
            self::Requested => 'purple',
            self::Pending => 'warning',
            self::Confirmed => 'primary',
            self::CheckedIn => 'info',
            self::Completed => 'success',
            self::NoShow => 'danger',
            self::Cancelled, self::Expired => 'secondary',
        };
    }

    /**
     * Where staff can move a visit from this status (the lifecycle above).
     *
     * @return list<self>
     */
    public function nextStatuses(): array
    {
        return match ($this) {
            self::Requested, self::Pending => [self::Confirmed, self::Cancelled],
            self::Confirmed => [self::CheckedIn, self::NoShow, self::Cancelled],
            self::CheckedIn => [self::Completed],
            self::Completed, self::Cancelled, self::NoShow, self::Expired => [],
        };
    }

    public function canBecome(self $next): bool
    {
        return in_array($next, $this->nextStatuses(), true);
    }

    /** Statuses that occupy a time slot (used by availability & overlap checks). */
    /** A booked visit that can still be moved, cancelled or listed as coming up: requested or confirmed. */
    public static function stillToCome(): array
    {
        return [self::Requested, self::Confirmed];
    }

    public static function blocking(): array
    {
        return [self::Requested, self::Pending, self::Confirmed, self::CheckedIn];
    }

    /**
     * What a session in this status means for each person in it: held, they came; a no-show, they didn't;
     * called off, nobody did; otherwise they're expected. The database applies it on every change (the
     * appointment tables' triggers are written from this), so it's stated here once.
     */
    public function attendance(): Attendance
    {
        return match ($this) {
            self::Completed => Attendance::Attended,
            self::NoShow => Attendance::Absent,
            self::Cancelled, self::Expired => Attendance::Cancelled,
            default => Attendance::Expected,
        };
    }
}
