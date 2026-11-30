<?php

namespace App\Models;

use App\Enums\Channel;
use App\Enums\ReminderStatus;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AppointmentReminder extends Model
{
    use BelongsToOrganization, RecordsAuthors;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => ReminderStatus::class,
            'channel' => Channel::class,
            'scheduled_at' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Appointment, $this> */
    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    /** @return BelongsTo<PatientMessage, $this> */
    public function message(): BelongsTo
    {
        return $this->belongsTo(PatientMessage::class, 'patient_message_id');
    }
}
