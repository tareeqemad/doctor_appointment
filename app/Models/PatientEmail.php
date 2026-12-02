<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuditTrail;
use App\Models\Concerns\RecordsAuthors;
use App\Support\BlindIndex;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PatientEmail extends Model
{
    use BelongsToOrganization, RecordsAuditTrail, RecordsAuthors;

    protected $guarded = ['id'];

    /** As the database defaults it: nobody is emailed until they agree. */
    protected $attributes = ['can_receive_email' => false];

    protected function casts(): array
    {
        return [
            'email' => 'encrypted',
            'is_primary' => 'boolean',
            'can_receive_email' => 'boolean',
        ];
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /** Stores the address encrypted and keeps the blind index in sync. */
    protected function email(): Attribute
    {
        return Attribute::set(fn (string $value) => [
            'email' => encrypt(mb_strtolower(trim($value)), false),
            'email_hash' => BlindIndex::email($value, $this->organization_id),
        ]);
    }
}
