<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One step of a visit's flow. The latest row is the current stage; created_at is when it moved. */
class AppointmentStageChange extends Model
{
    use BelongsToOrganization, RecordsAuthors;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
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
}
