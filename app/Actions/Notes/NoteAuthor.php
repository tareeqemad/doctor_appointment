<?php

namespace App\Actions\Notes;

use App\Models\Appointment;
use App\Models\ProgressNote;
use App\Models\User;

/**
 * Who may write and sign a visit's note: someone who writes clinical notes (notes.write) and is that
 * visit's provider, or anyone with notes.write when the provider has no sign-in of their own (a coach
 * the practice owner documents for), once the session has happened (isHeld): a future visit has no
 * note, so signing can't mark it completed and free its time. Who may read a note:
 * canRead, the one place that says it (ClientNotes asks it for every note it shows).
 */
final class NoteAuthor
{
    /** A note is for a session that happened: past, and held (not cancelled, missed or still a request). */
    public static function isHeld(Appointment $visit): bool
    {
        return $visit->starts_at->isPast() && in_array($visit->status, Appointment::HELD, true);
    }

    /**
     * Whether someone may read this signed note: today, anyone who writes clinical notes (the front desk
     * never does). A rule about the note itself (only its author, a supervisor of its provider) goes here,
     * and every screen that shows notes follows it.
     */
    public static function canRead(User $user, ProgressNote $note): bool
    {
        return $user->can('notes.write');
    }

    /** Whether someone reads clinical notes at all: what decides if a screen has a notes section. */
    public static function readsNotes(User $user): bool
    {
        return $user->can('notes.write');
    }

    public static function canWrite(User $user, Appointment $visit): bool
    {
        $visit->loadMissing('provider');

        return $user->can('notes.write') && in_array($visit->provider->user_id, [null, $user->id], true) && self::isHeld($visit);
    }
}
