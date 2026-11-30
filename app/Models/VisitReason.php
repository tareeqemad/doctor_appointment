<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What the patient says ("Back pain"). The agent maps it to a reason; the reason picks the type. */
class VisitReason extends Model
{
    use BelongsToOrganization;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_staff_review_required' => 'boolean',
            'is_bookable_by_agent' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<AppointmentType, $this> */
    public function appointmentType(): BelongsTo
    {
        return $this->belongsTo(AppointmentType::class);
    }

    /** @return BelongsTo<FormTemplate, $this> */
    public function intakeFormTemplate(): BelongsTo
    {
        return $this->belongsTo(FormTemplate::class, 'intake_form_template_id');
    }
}
