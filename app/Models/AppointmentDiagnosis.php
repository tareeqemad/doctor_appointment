<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A diagnosis a session addressed, at its rank (1 = A, the first pointer on a superbill or claim).
 * A clinical record: the database lets only the specialty's clinicians read it.
 */
class AppointmentDiagnosis extends Model
{
    use BelongsToOrganization, RecordsAuthors;

    protected $guarded = ['id'];

    /** @return BelongsTo<Appointment, $this> */
    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    /** @return BelongsTo<PatientDiagnosis, $this> */
    public function patientDiagnosis(): BelongsTo
    {
        return $this->belongsTo(PatientDiagnosis::class);
    }
}
