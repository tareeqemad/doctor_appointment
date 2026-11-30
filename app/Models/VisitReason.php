<?php

namespace App\Models;

use App\Enums\Urgency;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** What the patient says ("Back pain"). The agent maps it to a reason; the reason picks the type. */
class VisitReason extends Model
{
    use BelongsToOrganization, RecordsAuthors;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'urgency' => Urgency::class,
            'is_staff_review_required' => 'boolean',
            'can_agent_book' => 'boolean',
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

    /** @return HasMany<Appointment, $this> */
    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    /** @return HasMany<FollowUpRequest, $this> */
    public function followUpRequests(): HasMany
    {
        return $this->hasMany(FollowUpRequest::class);
    }
}
