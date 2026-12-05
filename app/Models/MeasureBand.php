<?php

namespace App\Models;

use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What a range of a measure's total means (PHQ-9 10–14: Moderate), from the lowest band (level 1) up. */
class MeasureBand extends Model
{
    use RecordsAuthors;

    protected $guarded = ['id'];

    /** @return BelongsTo<Measure, $this> */
    public function measure(): BelongsTo
    {
        return $this->belongsTo(Measure::class);
    }
}
