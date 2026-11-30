<?php

namespace App\Models;

use App\Enums\OverriddenRule;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A scheduling rule staff broke on purpose, with the reason. */
class AppointmentRuleOverride extends Model
{
    use BelongsToOrganization, RecordsAuthors;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'rule_code' => OverriddenRule::class,
        ];
    }

    /** @return BelongsTo<Appointment, $this> */
    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    /** @return BelongsTo<SchedulingRule, $this> */
    public function schedulingRule(): BelongsTo
    {
        return $this->belongsTo(SchedulingRule::class);
    }
}
