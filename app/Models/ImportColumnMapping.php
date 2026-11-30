<?php

namespace App\Models;

use App\Enums\ImportEntity;
use App\Enums\ImportTransform;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Model;

/** "Pt Name" in the old program → first_name / last_name. */
class ImportColumnMapping extends Model
{
    use BelongsToOrganization, RecordsAuthors;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'transform' => ImportTransform::class,
            'entity' => ImportEntity::class,
        ];
    }
}
