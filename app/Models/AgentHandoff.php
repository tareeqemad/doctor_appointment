<?php

namespace App\Models;

use App\Enums\HandoffMode;
use App\Enums\HandoffReason;
use App\Enums\TaskPriority;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The agent handing a conversation to a person. Every handoff is also a task. */
class AgentHandoff extends Model
{
    use BelongsToOrganization;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'handoff_mode' => HandoffMode::class,
            'reason_code' => HandoffReason::class,
            'urgency' => TaskPriority::class,
            'accepted_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<AgentConversation, $this> */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(AgentConversation::class, 'agent_conversation_id');
    }

    /** @return BelongsTo<Task, $this> */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    /** @return BelongsTo<AgentEscalationRule, $this> */
    public function escalationRule(): BelongsTo
    {
        return $this->belongsTo(AgentEscalationRule::class, 'agent_escalation_rule_id');
    }

    /** @return BelongsTo<User, $this> */
    public function acceptedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'accepted_by_user_id');
    }
}
