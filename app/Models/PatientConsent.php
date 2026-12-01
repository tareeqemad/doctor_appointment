<?php

namespace App\Models;

use App\Enums\ConsentPurpose;
use App\Enums\ConsentSource;
use App\Enums\ConsentType;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuditTrail;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One consent decision (granted or refused/withdrawn). Append-only: the latest row per consent_type is the current choice. */
class PatientConsent extends Model
{
    use BelongsToOrganization, RecordsAuditTrail, RecordsAuthors;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'purpose' => ConsentPurpose::class,
            'consent_type' => ConsentType::class,
            'source' => ConsentSource::class,
            'is_granted' => 'boolean',
            'decided_at' => 'datetime',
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
}
