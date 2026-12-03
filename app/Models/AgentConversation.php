<?php

namespace App\Models;

use App\Enums\Channel;
use App\Enums\ConversationOutcome;
use App\Enums\ConversationStatus;
use App\Enums\Direction;
use App\Enums\HandoffReason;
use App\Enums\VerificationMethod;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\HasPublicUlid;
use App\Models\Concerns\RecordsAuthors;
use Database\Factories\AgentConversationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One call, SMS thread or web chat with the AI agent. */
class AgentConversation extends Model
{
    /** @use HasFactory<AgentConversationFactory> */
    use BelongsToOrganization, HasFactory, HasPublicUlid, RecordsAuthors;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'channel' => Channel::class,
            'direction' => Direction::class,
            'status' => ConversationStatus::class,
            'outcome' => ConversationOutcome::class,
            'summary' => 'encrypted',
            'reply_to' => 'encrypted',
            'caller_name' => 'encrypted',
            'ended_at' => 'datetime',
        ];
    }

    /**
     * NULL until the caller is identified.
     *
     * @return BelongsTo<Patient, $this>
     */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /** @return BelongsTo<Location, $this> */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /** @return BelongsTo<AiPrompt, $this> */
    public function prompt(): BelongsTo
    {
        return $this->belongsTo(AiPrompt::class, 'ai_prompt_id');
    }

    /** @return HasMany<AgentMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(AgentMessage::class)->orderBy('created_at')->orderBy('id');
    }

    /** @return HasMany<AgentToolCall, $this> */
    public function toolCalls(): HasMany
    {
        return $this->hasMany(AgentToolCall::class)->orderBy('created_at')->orderBy('id');
    }

    /** @return HasMany<AgentHandoff, $this> */
    public function handoffs(): HasMany
    {
        return $this->hasMany(AgentHandoff::class);
    }

    /** @return HasMany<IdentityVerification, $this> */
    public function identityVerifications(): HasMany
    {
        return $this->hasMany(IdentityVerification::class);
    }

    /**
     * The caller proved on this call to be this patient, as surely as the clinic asks
     * (Settings → Caller identity): a texted code, or their details when the clinic accepts that
     * and nothing about the call looked off (risk signals). The rule Pulse follows before it shows
     * or changes visits, and before the clinic's rules approve a booking.
     */
    public function hasConfirmed(Patient $patient): bool
    {
        $checks = $this->identityVerifications()->where('patient_id', $patient->id)->where('is_successful', true)->latest('id')->get();

        if ($checks->contains('method', VerificationMethod::SmsCode)) {
            return true;
        }

        $answered = $checks->firstWhere('method', VerificationMethod::NameAndDob);

        return $answered !== null && ! OrganizationSettings::current()->identity_check->needsCode($answered->risk_signals?->isNotEmpty() ?? true);
    }

    /** Pulse handed this call to the clinic as a crisis (a red-flag safety rule). */
    public function hadCrisis(): bool
    {
        return $this->handoffs()->where('reason_code', HandoffReason::RedFlag)->exists();
    }

    /** @return HasMany<AgentConversationReview, $this> */
    public function reviews(): HasMany
    {
        return $this->hasMany(AgentConversationReview::class);
    }

    /**
     * Appointments booked in this conversation.
     *
     * @return HasMany<Appointment, $this>
     */
    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    /**
     * The clinic number the patient dialled or texted.
     *
     * @return BelongsTo<OrganizationPhoneNumber, $this>
     */
    public function organizationPhoneNumber(): BelongsTo
    {
        return $this->belongsTo(OrganizationPhoneNumber::class);
    }
}
