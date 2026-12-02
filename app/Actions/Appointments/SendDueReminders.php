<?php

namespace App\Actions\Appointments;

use App\Enums\AppointmentStatus;
use App\Enums\MessageKind;
use App\Enums\ReminderKind;
use App\Enums\ReminderStatus;
use App\Models\AppointmentReminder;
use App\Models\PatientMessage;
use Illuminate\Support\Facades\DB;

/**
 * Sends the current clinic's reminders that are due, to everyone expected at each session. A session
 * cancelled or moved meanwhile gets a skipped reminder rather than a wrong one; a person with no number
 * to text is a recipient with no message.
 */
class SendDueReminders
{
    public function __construct(private MessageAboutAppointment $messageAbout) {}

    /** @return int reminders handled */
    public function handle(): int
    {
        $handled = 0;

        // In batches: a busy clinic can have hundreds due at once (e.g. after the job was stopped).
        AppointmentReminder::with('appointment.patient', 'appointment.provider', 'appointment.location', 'appointment.attendees.patient')   // what each message needs, for the whole batch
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

    /** To each person still expected at the session, with their own link; a session that's off by now is skipped. */
    private function send(AppointmentReminder $reminder): void
    {
        $visit = $reminder->appointment;
        $stillOn = in_array($visit->status, [AppointmentStatus::Confirmed, AppointmentStatus::Pending], true) && $visit->starts_at->isFuture();

        DB::transaction(function () use ($reminder, $visit, $stillOn) {
            // ahead: in the clinic's hours where they are; to join: now, it's the session's own time
            $texts = match (true) {
                ! $stillOn => collect(),
                $reminder->kind === ReminderKind::Join => $this->messageAbout->handle($visit, MessageKind::Join),
                default => $this->messageAbout->handle($visit, MessageKind::Reminder, politely: true),
            };
            // a text waiting for the texting hours is on its way (messages:send-queued); whether it reached them is its own status
            $texts->each(fn (?PatientMessage $text, int $patientId) => $reminder->recipients()->create(['patient_id' => $patientId, 'patient_message_id' => $text?->id]));
            $reminder->update(['status' => $stillOn ? ReminderStatus::Sent : ReminderStatus::Skipped]);
        });
    }
}
