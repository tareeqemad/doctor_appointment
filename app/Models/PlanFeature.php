<?php

namespace App\Models;

use App\Enums\Feature;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One feature a plan unlocks. */
class PlanFeature extends Model
{
    use RecordsAuthors;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'feature' => Feature::class,
        ];
    }

    /** @return BelongsTo<Plan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }
}
