<?php

namespace App\Enums;

/**
 * Who a visit type is for: one person, or a couple or family seen together. A session's type is for
 * its people (the database checks): a couple's session is of a couple's type, one person's of an
 * individual type. So the type's name says what kind of session it is, and no screen repeats it.
 */
enum TypeAudience: string
{
    case Individual = 'individual';
    case Couple = 'couple';
    case Family = 'family';

    public function label(): string
    {
        return match ($this) {
            self::Individual => 'One person',
            self::Couple => 'A couple',
            self::Family => 'A family',
        };
    }

    /** The audience a session with this couple or family (or with no one else: null) is for. */
    public static function for(?PatientGroupKind $kind): self
    {
        return $kind === null ? self::Individual : self::from($kind->value);
    }
}
