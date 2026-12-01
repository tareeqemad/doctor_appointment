<?php

namespace App\Actions\Appointments;

use App\Enums\AppointmentStatus;
use App\Enums\ReminderStatus;
use App\Models\AppointmentReminder;

/**
 * Sends the current clinic's reminders that are due. A visit that was cancelled or moved meanwhile,
 * or a patient with no number to text, gets a skipped reminder rather than a wrong one.
 */
class SendDueReminders
{
    public function __construct(private TextAboutAppointment $textAbout) {}

    /** @return int reminders handled */
    public function handle(): int
    {
        $due = AppointmentReminder::with('appointment')
            ->where('status', ReminderStatus::Scheduled)
            ->where('scheduled_at', '<=', now())
            ->orderBy('scheduled_at')
            ->get();

        foreach ($due as $reminder) {
            $visit = $reminder->appointment;
            $stillOn = in_array($visit->status, [AppointmentStatus::Confirmed, AppointmentStatus::Pending], true) && $visit->starts_at->isFuture();
            $message = $stillOn ? $this->textAbout->handle($visit, TextAboutAppointment::REMINDER) : null;

            $reminder->update([
                'status' => $message === null ? ReminderStatus::Skipped : ($message->status->value === 'sent' ? ReminderStatus::Sent : ReminderStatus::Failed),
                'patient_message_id' => $message?->id,
            ]);
        }

        return $due->count();
    }
}
