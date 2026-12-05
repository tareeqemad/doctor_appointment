<?php

namespace App\Models;

use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One question of a measure. A critical one (a safety question) answered above 0 asks for someone at once. */
class MeasureItem extends Model
{
    use RecordsAuthors;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_critical' => 'boolean',
        ];
    }

    /** @return BelongsTo<Measure, $this> */
    public function measure(): BelongsTo
    {
        return $this->belongsTo(Measure::class);
    }

    /** Its key on the measure's form (phq9item09): the answer to it is kept under this key. */
    public function fieldKey(): string
    {
        return sprintf('%sitem%02d', $this->measure->code, $this->position);
    }
}
