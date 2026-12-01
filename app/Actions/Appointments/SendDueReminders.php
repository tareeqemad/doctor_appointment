<?php

namespace App\Actions\Appointments;

use App\Enums\AppointmentStatus;
use App\Enums\MessageStatus;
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
        $handled = 0;

        // In batches: a busy clinic can have hundreds due at once (e.g. after the job was stopped).
        AppointmentReminder::with('appointment')
            ->where('status', ReminderStatus::Scheduled)
            ->where('scheduled_at', '<=', now())
            ->chunkById(200, function ($due) use (&$handled) {
                foreach ($due as $reminder) {
                    $this->send($reminder);
                    $handled++;
                }
            });

        return $handled;
    }

    private function send(AppointmentReminder $reminder): void
    {
        $visit = $reminder->appointment;
        $stillOn = in_array($visit->status, [AppointmentStatus::Confirmed, AppointmentStatus::Pending], true) && $visit->starts_at->isFuture();
        $message = $stillOn ? $this->textAbout->handle($visit, TextAboutAppointment::REMINDER, politely: true) : null;

        $reminder->update([
            // a text waiting for the texting hours is on its way (messages:send-queued)
            'status' => match (true) {
                $message === null => ReminderStatus::Skipped,
                $message->status === MessageStatus::Failed => ReminderStatus::Failed,
                default => ReminderStatus::Sent,
            },
            'patient_message_id' => $message?->id,
        ]);
    }
}
