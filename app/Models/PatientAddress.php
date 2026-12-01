<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuditTrail;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PatientAddress extends Model
{
    use BelongsToOrganization, RecordsAuditTrail, RecordsAuthors;

    protected $table = 'patient_addresses';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'address_line1' => 'encrypted',
            'address_line2' => 'encrypted',
            'is_primary' => 'boolean',
            'starts_on' => 'date',
            'ends_on' => 'date',
        ];
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }
}
