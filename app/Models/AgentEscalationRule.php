<?php

namespace App\Models;

use App\Enums\EscalationAction;
use App\Enums\EscalationRuleType;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\HasPublicUlid;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/** Red-flag symptoms and never-automate topics, approved by a clinician. */
class AgentEscalationRule extends Model
{
    use BelongsToOrganization, HasPublicUlid, RecordsAuthors;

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

    /** Every active crisis rule approved: Pulse may take live calls (Settings → Pulse safety). */
    public static function crisisRulesApproved(): bool
    {
        return self::clinicsWithCrisisRulesApproved([tenant_id()])->isNotEmpty();
    }

    /**
     * Of these clinics, those that have crisis rules and a clinician approved every active one.
     *
     * @param  list<int>  $clinicIds
     * @return Collection<int, int>
     */
    public static function clinicsWithCrisisRulesApproved(array $clinicIds): Collection
    {
        return self::whereIn('organization_id', $clinicIds)->where('rule_type', EscalationRuleType::RedFlag)->where('is_active', true)
            ->groupBy('organization_id')->havingRaw('count(*) filter (where approved_at is null) = 0')->pluck('organization_id');
    }

    /** Pulse follows a rule only once a clinician approved its current wording. */
    public function isApproved(): bool
    {
        return $this->approved_at !== null;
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
