<?php

namespace App\Models;

use App\Enums\Actor;
use App\Enums\Channel;
use App\Enums\OutreachOutcome;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FollowUpOutreachAttempt extends Model
{
    use BelongsToOrganization;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'outcome' => OutreachOutcome::class,
            'channel' => Channel::class,
            'attempted_by_type' => Actor::class,
            'attempted_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<FollowUpRequest, $this> */
    public function followUpRequest(): BelongsTo
    {
        return $this->belongsTo(FollowUpRequest::class);
    }

    /** @return BelongsTo<User, $this> */
    public function attemptedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'attempted_by_user_id');
    }

    /** @return BelongsTo<AgentConversation, $this> */
    public function agentConversation(): BelongsTo
    {
        return $this->belongsTo(AgentConversation::class);
    }

    /** @return BelongsTo<PatientMessage, $this> */
    public function message(): BelongsTo
    {
        return $this->belongsTo(PatientMessage::class, 'patient_message_id');
    }
}
