<?php

namespace App\Models;

use App\Enums\RulePeriod;
use App\Enums\SchedulingRuleType;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A rule across blocks, e.g. at most 3 new patients a day. provider_id NULL = whole organization. */
class SchedulingRule extends Model
{
    use BelongsToOrganization, RecordsAuthors;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'per_period' => RulePeriod::class,
            'rule_type' => SchedulingRuleType::class,
            'params' => 'array',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Provider, $this> */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }

    /** @return BelongsTo<AppointmentType, $this> */
    public function appointmentType(): BelongsTo
    {
        return $this->belongsTo(AppointmentType::class);
    }
}
