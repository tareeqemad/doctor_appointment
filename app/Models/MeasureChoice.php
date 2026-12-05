<?php

namespace App\Models;

use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An answer a measure's questions offer, and the points it is worth. */
class MeasureChoice extends Model
{
    use RecordsAuthors;

    protected $guarded = ['id'];

    /** @return BelongsTo<Measure, $this> */
    public function measure(): BelongsTo
    {
        return $this->belongsTo(Measure::class);
    }
}
