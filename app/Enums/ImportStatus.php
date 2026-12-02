<?php

namespace App\Enums;

use App\Contracts\HasBadge;

/** Where an import from an old system is: checked, importing (or booking), done, or stopped partway. */
enum ImportStatus: string implements HasBadge
{
    case Uploaded = 'uploaded';
    case Mapping = 'mapping';
    case Validating = 'validating';
    case Importing = 'importing';
    case Done = 'done';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Uploaded => 'Uploaded',
            self::Mapping => 'Not imported yet',
            self::Validating => 'Checking',
            self::Importing => 'Importing',
            self::Done => 'Imported',
            self::Failed => 'Stopped partway',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Uploaded, self::Mapping => 'secondary',
            self::Validating, self::Importing => 'info',
            self::Done => 'success',
            self::Failed => 'danger',
        };
    }
}
