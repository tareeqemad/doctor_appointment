<?php

namespace App\Models;

use App\Enums\RiskSignal;
use App\Enums\VerificationMethod;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Casts\AsEnumCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One attempt to check who a caller or link user is. */
class IdentityVerification extends Model
{
    use BelongsToOrganization, RecordsAuthors;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'method' => VerificationMethod::class,
            'is_successful' => 'boolean',
            'risk_signals' => AsEnumCollection::of(RiskSignal::class),
        ];
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /** @return BelongsTo<AgentConversation, $this> */
    public function agentConversation(): BelongsTo
    {
        return $this->belongsTo(AgentConversation::class);
    }

    /** @return BelongsTo<Task, $this> */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    /** @return BelongsTo<PatientAccessToken, $this> */
    public function accessToken(): BelongsTo
    {
        return $this->belongsTo(PatientAccessToken::class, 'patient_access_token_id');
    }
}
