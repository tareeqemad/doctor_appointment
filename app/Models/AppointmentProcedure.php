<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One code a session is billed as (CPT or HCPCS), with its fee: position 1 is its main code, copied from
 * its type at booking; an add-on follows it (90785 beside 90837).
 */
class AppointmentProcedure extends Model
{
    use BelongsToOrganization, RecordsAuthors;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'units' => 'integer',
            'fee_cents' => 'integer',
        ];
    }

    /** @return BelongsTo<Appointment, $this> */
    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    /** What the clinic calls the code (its procedure_codes list), e.g. "Psychotherapy, 53 min or more". */
    public function label(): ?string
    {
        return constant_name('procedure_codes', $this->procedure_code);
    }
}
