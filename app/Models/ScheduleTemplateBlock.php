<?php

namespace App\Models;

use App\Enums\AppointmentCategory;
use App\Enums\BlockType;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuthors;
use Database\Factories\ScheduleTemplateBlockFactory;
use Illuminate\Database\Eloquent\Casts\AsEnumCollection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A block of time in a template and who may book it. */
class ScheduleTemplateBlock extends Model
{
    /** @use HasFactory<ScheduleTemplateBlockFactory> */
    use BelongsToOrganization, HasFactory, RecordsAuthors;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'block_type' => BlockType::class,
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
}
