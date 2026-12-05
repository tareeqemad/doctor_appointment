<?php

namespace App\Models;

use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A standard questionnaire the app scores (PHQ-9, GAD-7), shared by every clinic and kept by the platform:
 * its questions, the points of each answer and what the total means are the instrument's, never a clinic's.
 * A clinic sends it as a form (FormTemplate::measure).
 */
class Measure extends Model
{
    use RecordsAuthors;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<MeasureItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(MeasureItem::class)->orderBy('position');
    }

    /** @return HasMany<MeasureChoice, $this> */
    public function choices(): HasMany
    {
        return $this->hasMany(MeasureChoice::class)->orderBy('points');
    }

    /** @return HasMany<MeasureBand, $this> */
    public function bands(): HasMany
    {
        return $this->hasMany(MeasureBand::class)->orderBy('level');
    }

    /** @return BelongsTo<Specialty, $this> */
    public function specialty(): BelongsTo
    {
        return $this->belongsTo(Specialty::class);
    }

    /** As the clinic's form is named: "PHQ-9 (depression)". */
    public function title(): string
    {
        return "{$this->name} ({$this->screens_for})";
    }
}
