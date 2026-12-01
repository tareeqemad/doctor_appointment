<?php

namespace App\Models;

use App\Enums\IdentifierType;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuditTrail;
use App\Models\Concerns\RecordsAuthors;
use App\Support\BlindIndex;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Another number for the same patient, e.g. the chart number in the old program. */
class PatientIdentifier extends Model
{
    use BelongsToOrganization, RecordsAuditTrail, RecordsAuthors;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'identifier_type' => IdentifierType::class,
            'value' => 'encrypted',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /** Stores the value encrypted and keeps the blind index in sync. */
    protected function value(): Attribute
    {
        return Attribute::set(fn (string $value) => [
            'value' => encrypt($value, false),
            'value_hash' => BlindIndex::value($value, $this->organization_id),
        ]);
    }
}
