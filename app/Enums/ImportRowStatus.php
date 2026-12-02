<?php

namespace App\Enums;

use App\Contracts\HasBadge;

/** A line of an import: ready, brought in, left as it was (on purpose), not brought in (why is on the row), or for a person to look at. */
enum ImportRowStatus: string implements HasBadge
{
    case Pending = 'pending';
    case Imported = 'imported';
    case Skipped = 'skipped';
    case Failed = 'failed';
    case NeedsReview = 'needs_review';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Ready',
            self::Imported => 'Imported',
            self::Skipped => 'Left as is',
            self::Failed => 'Not imported',
            self::NeedsReview => 'To review',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Pending => 'primary',
            self::Imported => 'success',
            self::Skipped => 'secondary',
            self::Failed, self::NeedsReview => 'warning',
        };
    }
}
