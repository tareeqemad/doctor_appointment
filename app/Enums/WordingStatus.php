<?php

namespace App\Enums;

use App\Contracts\HasBadge;

/** Whose words a clinic sends for a message (MessageWords). */
enum WordingStatus: string implements HasBadge
{
    /** The platform's suggestion: a change to it reaches the clinic at once. */
    case Suggested = 'suggested';

    /** The clinic's own words. */
    case Own = 'own';

    /** The clinic's own words, and the suggestion changed since it wrote them. */
    case SuggestionChanged = 'suggestion_changed';

    public function label(): string
    {
        return match ($this) {
            self::Suggested => 'Suggested',
            self::Own => 'Your words',
            self::SuggestionChanged => 'New suggestion',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Suggested => 'secondary',
            self::Own => 'primary',
            self::SuggestionChanged => 'warning',
        };
    }
}
