<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A superbill line's pointer at one of its superbill's diagnoses, at its position. Written with its superbill, never changed. */
class SuperbillLineDiagnosis extends Model
{
    use BelongsToOrganization, RecordsAuthors;

    protected $guarded = ['id'];

    /** @return BelongsTo<SuperbillLine, $this> */
    public function line(): BelongsTo
    {
        return $this->belongsTo(SuperbillLine::class, 'superbill_line_id');
    }

    /** @return BelongsTo<SuperbillDiagnosis, $this> */
    public function diagnosis(): BelongsTo
    {
        return $this->belongsTo(SuperbillDiagnosis::class, 'superbill_diagnosis_id');
    }

    /** @return BelongsTo<Superbill, $this> */
    public function superbill(): BelongsTo
    {
        return $this->belongsTo(Superbill::class);
    }
}
