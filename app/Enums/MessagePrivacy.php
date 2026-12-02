<?php

namespace App\Enums;

/**
 * How much a client's texts, emails and calendar entries say. A lock screen, a shared phone, a family
 * calendar: someone else may read them, and that they see a therapist is theirs to tell. Discreet by
 * default; each client may ask for another (HIPAA: confidential communications), and the link always
 * holds everything, behind their date of birth where it's clinical.
 */
enum MessagePrivacy: string
{
    /** "You have an appointment on Wed, Mar 3 at 10:00 AM": no provider, no "session", nothing to read into. */
    case Discreet = 'discreet';

    /** Who it's with and the clinic's word for it ("your session with Dana Hart"). */
    case Standard = 'standard';

    /** As standard, greeting them by first name, with the video room's link. */
    case Detailed = 'detailed';

    public function label(): string
    {
        return match ($this) {
            self::Discreet => 'Discreet',
            self::Standard => 'Standard',
            self::Detailed => 'Detailed',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Discreet => 'Only the day and time and a link: no provider, no "session". Safe on a lock screen or a shared phone.',
            self::Standard => 'Who the session is with, in your clinic\'s words.',
            self::Detailed => 'Their first name, who it\'s with, and the video link.',
        };
    }

    /** @return list<array{value: string, label: string, description: string}> each level, to choose from */
    public static function options(): array
    {
        return array_map(fn (self $level) => ['value' => $level->value, 'label' => $level->label(), 'description' => $level->description()], self::cases());
    }

    /** Says who the session is with. */
    public function namesProvider(): bool
    {
        return $this !== self::Discreet;
    }
}
