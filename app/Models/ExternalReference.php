<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** The id a record had in an old program, so a re-import updates instead of duplicating. */
class ExternalReference extends Model
{
    use BelongsToOrganization;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'imported_at' => 'datetime',
        ];
    }

    /** @return MorphTo<Model, $this> */
    public function record(): MorphTo
    {
        return $this->morphTo();
    }
}
