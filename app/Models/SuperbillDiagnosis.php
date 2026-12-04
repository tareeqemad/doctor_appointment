<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A diagnosis a superbill lists, at its position (1 prints as A). Written with its superbill, never changed. */
class SuperbillDiagnosis extends Model
{
    use BelongsToOrganization, RecordsAuthors;

    protected $guarded = ['id'];

    /** @return BelongsTo<Superbill, $this> */
    public function superbill(): BelongsTo
    {
        return $this->belongsTo(Superbill::class);
    }

    /** @return BelongsTo<PatientDiagnosis, $this> */
    public function patientDiagnosis(): BelongsTo
    {
        return $this->belongsTo(PatientDiagnosis::class);
    }

    /** As printed: A for the first, up to L. */
    public function letter(): string
    {
        return chr(ord('A') + $this->position - 1);
    }
}
