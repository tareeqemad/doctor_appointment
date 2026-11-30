<?php

namespace App\Enums;

enum ImportRowStatus: string
{
    case Pending = 'pending';
    case Imported = 'imported';
    case Skipped = 'skipped';
    case Failed = 'failed';
    case NeedsReview = 'needs_review';
}
