<?php

namespace App\Models;

use App\Enums\ImportField;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Model;

/** "Dr. Smith" in the old program → a provider, "FU" → an appointment type. */
class ImportValueMapping extends Model
{
    use BelongsToOrganization, RecordsAuthors;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'field' => ImportField::class,
        ];
    }
}
