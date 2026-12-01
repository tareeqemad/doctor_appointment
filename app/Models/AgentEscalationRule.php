<?php

namespace App\Models;

use App\Enums\EscalationAction;
use App\Enums\EscalationRuleType;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Red-flag symptoms and never-automate topics, approved by a clinician. */
class AgentEscalationRule extends Model
{
    use BelongsToOrganization, RecordsAuthors;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'action' => EscalationAction::class,
            'rule_type' => EscalationRuleType::class,
            'match_definition' => 'array',
            'approved_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<AppointmentType, $this> */
    public function appointmentType(): BelongsTo
    {
        return $this->belongsTo(AppointmentType::class);
    }

    /** @return BelongsTo<User, $this> */
    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_user_id');
    }
}
