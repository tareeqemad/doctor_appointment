<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\Filterable;
use App\Models\Concerns\HasPublicUlid;
use App\Models\Concerns\RecordsAuthors;
use Database\Factories\ScheduleTemplateFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A provider's week at a location. */
class ScheduleTemplate extends Model
{
    /** @use HasFactory<ScheduleTemplateFactory> */
    use BelongsToOrganization, Filterable, HasFactory, HasPublicUlid, RecordsAuthors;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'is_date_override' => 'boolean',
        ];
    }

    /** @return BelongsTo<Provider, $this> */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }

    /** @return BelongsTo<Location, $this> */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /** @return HasMany<ScheduleTemplateBlock, $this> */
    public function blocks(): HasMany
    {
        return $this->hasMany(ScheduleTemplateBlock::class)->orderBy('day_of_week')->orderBy('start_time');
    }
}
