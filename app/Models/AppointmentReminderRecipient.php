<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One person a reminder went to, and the message they got (none: no number that takes texts). */
class AppointmentReminderRecipient extends Model
{
    use BelongsToOrganization, RecordsAuthors;

    protected $guarded = ['id'];

    /** @return BelongsTo<AppointmentReminder, $this> */
    public function reminder(): BelongsTo
    {
        return $this->belongsTo(AppointmentReminder::class, 'appointment_reminder_id');
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /** @return BelongsTo<PatientMessage, $this> */
    public function message(): BelongsTo
    {
        return $this->belongsTo(PatientMessage::class, 'patient_message_id');
    }
}
