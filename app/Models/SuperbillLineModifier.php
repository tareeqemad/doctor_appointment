<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A modifier on a superbill line (95 for video), at its position. Written with its superbill, never changed. */
class SuperbillLineModifier extends Model
{
    use BelongsToOrganization, RecordsAuthors;

    protected $guarded = ['id'];

    /** @return BelongsTo<SuperbillLine, $this> */
    public function line(): BelongsTo
    {
        return $this->belongsTo(SuperbillLine::class, 'superbill_line_id');
    }
}
