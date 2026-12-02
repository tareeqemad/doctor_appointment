<?php

namespace App\Actions\Notes;

use App\Models\Appointment;
use App\Models\User;

/**
 * Who may write and sign a visit's note: someone who writes clinical notes (notes.write) and is that
 * visit's provider, or anyone with notes.write when the provider has no sign-in of their own (a coach
 * the practice owner documents for), once the session has happened (isHeld): a future visit has no
 * note, so signing can't mark it completed and free its time. Anyone with notes.write may read every note.
 */
final class NoteAuthor
{
    /** A note is for a session that happened: past, and held (not cancelled, missed or still a request). */
    public static function isHeld(Appointment $visit): bool
    {
        return $visit->starts_at->isPast() && in_array($visit->status, Appointment::HELD, true);
    }

    public static function canWrite(User $user, Appointment $visit): bool
    {
        $visit->loadMissing('provider');

        return $user->can('notes.write') && in_array($visit->provider->user_id, [null, $user->id], true) && self::isHeld($visit);
    }
}
