<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuditTrail;
use App\Models\Concerns\RecordsAuthors;
use App\Support\BlindIndex;
use Database\Factories\PatientPhoneFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A patient's phone number, encrypted at rest and searchable by number_hash. */
class PatientPhone extends Model
{
    /** @use HasFactory<PatientPhoneFactory> */
    use BelongsToOrganization, HasFactory, RecordsAuditTrail, RecordsAuthors;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'number' => 'encrypted',
            'is_primary' => 'boolean',
            'can_receive_sms' => 'boolean',
        ];
    }

    /** Setting the number stores it in E.164 and keeps the blind index in sync. */
    protected function number(): Attribute
    {
        return Attribute::set(fn (string $value) => [
            'number' => encrypt(BlindIndex::normalizePhone($value), false),
            'number_hash' => BlindIndex::phone($value, $this->organization_id),
        ]);
    }

    protected function formatted(): Attribute
    {
        return Attribute::get(fn () => phone_format($this->number));
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }
}
