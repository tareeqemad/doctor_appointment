<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Append-only history of the front-desk flow (feeds the flow board and wait times). */
class AppointmentStageChange extends Model
{
    use BelongsToOrganization;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'changed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Appointment, $this> */
    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    /** @return BelongsTo<VisitStage, $this> */
    public function fromStage(): BelongsTo
    {
        return $this->belongsTo(VisitStage::class, 'from_visit_stage_id');
    }

    /** @return BelongsTo<VisitStage, $this> */
    public function toStage(): BelongsTo
    {
        return $this->belongsTo(VisitStage::class, 'to_visit_stage_id');
    }

    /** @return BelongsTo<User, $this> */
    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by_user_id');
    }
}
