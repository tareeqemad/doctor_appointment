<?php

namespace App\Models;

use App\Enums\AppointmentCategory;
use App\Enums\BlockKind;
use App\Models\Concerns\BelongsToOrganization;
use Database\Factories\ScheduleTemplateBlockFactory;
use Illuminate\Database\Eloquent\Casts\AsEnumCollection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** A block of time in a template and who may book it. */
class ScheduleTemplateBlock extends Model
{
    /** @use HasFactory<ScheduleTemplateBlockFactory> */
    use BelongsToOrganization, HasFactory;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'block_kind' => BlockKind::class,
            'appointment_categories' => AsEnumCollection::of(AppointmentCategory::class),
            'can_agent_book' => 'boolean',
            'can_patient_book' => 'boolean',
        ];
    }

    /** @return BelongsTo<ScheduleTemplate, $this> */
    public function template(): BelongsTo
    {
        return $this->belongsTo(ScheduleTemplate::class, 'schedule_template_id');
    }

    /**
     * Optional: only these types may be booked here.
     *
     * @return BelongsToMany<AppointmentType, $this>
     */
    public function appointmentTypes(): BelongsToMany
    {
        return $this->belongsToMany(AppointmentType::class)->withTimestamps();
    }
}
