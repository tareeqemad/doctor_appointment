<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The score of a completed measure: its total, the band it fell in then, and whether a safety question
 * was answered above 0. A clinical record: only the measure's specialty's clinicians read it. Written
 * once, by the database (ScoreMeasure through ClinicalPkg::recordMeasureScore), never by hand.
 */
class PatientMeasureScore extends Model
{
    use BelongsToOrganization, RecordsAuthors;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'has_critical_answer' => 'boolean',
        ];
    }

    /** @return BelongsTo<PatientForm, $this> the completed form it scores (its client, measure and dates) */
    public function form(): BelongsTo
    {
        return $this->belongsTo(PatientForm::class, 'patient_form_id');
    }
}
