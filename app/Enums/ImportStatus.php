<?php

namespace App\Enums;

enum ImportStatus: string
{
    case Uploaded = 'uploaded';
    case Mapping = 'mapping';
    case Validating = 'validating';
    case Importing = 'importing';
    case Done = 'done';
    case Failed = 'failed';
}
