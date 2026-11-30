<?php

namespace App\Models;

use App\Enums\Actor;
use App\Enums\ConsentType;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One consent decision. Append-only: the latest row per consent_type is the current choice. */
class PatientConsent extends Model
{
    use BelongsToOrganization;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'consent_type' => ConsentType::class,
            'source' => Actor::class,
            'granted_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /**
     * The message that granted or revoked it, e.g. a "STOP" text.
     *
     * @return BelongsTo<PatientMessage, $this>
     */
    public function evidenceMessage(): BelongsTo
    {
        return $this->belongsTo(PatientMessage::class, 'evidence_patient_message_id');
    }

    /** Consents still in force. */
    public function scopeGranted(Builder $query): Builder
    {
        return $query->whereNull('revoked_at');
    }
}
