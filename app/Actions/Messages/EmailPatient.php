<?php

namespace App\Actions\Messages;

use App\Enums\Channel;
use App\Enums\Direction;
use App\Enums\MessageAuthor;
use App\Enums\MessageStatus;
use App\Mail\PatientEmail;
use App\Models\ClinicSettings;
use App\Models\Patient;
use App\Models\PatientMessage;
use App\Support\Messaging\PatientNotice;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Emails a client at the address they agreed to (ChangeEmailConsent), and keeps the email (encrypted)
 * in their file, like a text: one the clinic sends on its own waits for its hours (`$politely`), one
 * that fails and had to reach them becomes a call (MarkMessageFailed). Only for someone who agreed.
 */
class EmailPatient
{
    public function __construct(private MarkMessageFailed $markFailed) {}

    public function handle(Patient $patient, PatientNotice $notice, bool $politely = false, bool $mustReach = false, ?string $timezone = null): PatientMessage
    {
        $sendAt = $politely ? ClinicSettings::for($patient->organization_id)->nextTextingMoment(now(), $timezone) : now();
        $message = PatientMessage::create([
            'organization_id' => $patient->organization_id,
            'patient_id' => $patient->id,
            'appointment_id' => $notice->appointment?->id,
            'direction' => Direction::Outbound,
            'channel' => Channel::Email,
            'author_type' => MessageAuthor::System,
            'body' => $notice->kept(),
            'status' => MessageStatus::Queued,
            'send_after' => $sendAt->isFuture() ? $sendAt : null,
            'must_reach' => $mustReach,
        ]);
        $message->setRelation('patient', $patient);

        if ($message->send_after === null) {
            $this->deliver($message, $notice);
        }

        return $message;
    }

    /** Sends it now (one that waited: as it was kept, with the session's calendar as it is now), to the address they agree to now. */
    public function deliver(PatientMessage $message, ?PatientNotice $notice = null): void
    {
        $address = $message->patient->emailableAddress();
        if ($address === null) {
            $this->markFailed->handle($message, 'no email they agreed to');

            return;
        }

        try {
            $sent = Mail::to($address->email)->send(new PatientEmail($notice ?? PatientNotice::fromKept($message)));
            $message->update(['external_message_id' => $sent?->getMessageId(), 'status' => MessageStatus::Sent, 'sent_at' => now(), 'send_after' => null]);
        } catch (Throwable $failure) {
            report($failure);
            $this->markFailed->handle($message, 'the email failed to send');
        }
    }
}
