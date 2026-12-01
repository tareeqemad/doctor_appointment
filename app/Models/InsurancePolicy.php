<?php

namespace App\Models;

use App\Enums\CoveragePriority;
use App\Enums\SubscriberRelationship;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuditTrail;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class InsurancePolicy extends Model
{
    use BelongsToOrganization, RecordsAuditTrail, RecordsAuthors, SoftDeletes;

    protected $table = 'insurance_policies';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'subscriber_relationship' => SubscriberRelationship::class,
            'coverage_order' => CoveragePriority::class,
            'member_number' => 'encrypted',
            'subscriber_name' => 'encrypted',
            'subscriber_date_of_birth' => 'encrypted',
            'starts_on' => 'date',
            'ends_on' => 'date',
        ];
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /** @return BelongsTo<Payer, $this> */
    public function payer(): BelongsTo
    {
        return $this->belongsTo(Payer::class);
    }

    /** @return BelongsTo<PatientDocument, $this> */
    public function cardFront(): BelongsTo
    {
        return $this->belongsTo(PatientDocument::class, 'card_front_patient_document_id');
    }

    /** @return BelongsTo<PatientDocument, $this> */
    public function cardBack(): BelongsTo
    {
        return $this->belongsTo(PatientDocument::class, 'card_back_patient_document_id');
    }
}
