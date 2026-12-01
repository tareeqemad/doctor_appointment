<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Two charts someone looked at and said are different people (patient_id < other_patient_id): no longer suggested as duplicates. */
class PatientDuplicateDismissal extends Model
{
    use BelongsToOrganization, RecordsAuthors;

    protected $guarded = ['id'];

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /** @return BelongsTo<Patient, $this> */
    public function otherPatient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'other_patient_id');
    }
}
