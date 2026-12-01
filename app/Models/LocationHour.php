<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** When a location's front desk is open on one weekday (0 = Sunday); a day with none is closed. Working time is counted in these (BusinessClock). */
class LocationHour extends Model
{
    use BelongsToOrganization, RecordsAuthors;

    /** A new location's office hours until the clinic sets its own: Monday to Friday, 9 to 5. */
    public const DEFAULT_WEEK = [1 => ['09:00', '17:00'], 2 => ['09:00', '17:00'], 3 => ['09:00', '17:00'], 4 => ['09:00', '17:00'], 5 => ['09:00', '17:00']];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['day_of_week' => 'integer'];
    }

    /** @return BelongsTo<Location, $this> */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }
}
