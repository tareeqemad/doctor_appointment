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
use App\Services\Mail\ClinicMailbox;
use App\Services\Mail\EmailUnavailable;
use App\Services\Mail\MailboxError;
use App\Support\Messaging\PatientNotice;
use Throwable;

/**
 * Emails a client at the address they agreed to (ChangeEmailConsent), and keeps the email (encrypted)
 * in their file, like a text: one the clinic sends on its own waits for its hours (`$politely`), one
 * that fails and had to reach them becomes a call (MarkMessageFailed). Only for someone who agreed.
 * It goes from the clinic's own mailbox once that is on (ClinicMailbox); one the mailbox puts off
 * (busy, out of reach) is tried again, TRIES times in all, a few minutes apart.
 */
class EmailPatient
{
    public const TRIES = 3;

    public function __construct(private ClinicMailbox $mailbox, private MarkMessageFailed $markFailed) {}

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
            $id = $this->mailbox->send($message->organization_id, $address->email, new PatientEmail($notice ?? PatientNotice::fromKept($message)));
            $message->update(['external_message_id' => $id, 'status' => MessageStatus::Sent, 'sent_at' => now(), 'send_after' => null]);
        } catch (EmailUnavailable $paused) {
            $this->markFailed->handle($message, $paused->getMessage());
        } catch (MailboxError $error) {
            if ($error->isForLater() && $message->send_tries + 1 < self::TRIES) {
                $message->update(['send_tries' => $message->send_tries + 1, 'send_after' => now()->addMinutes(5 * ($message->send_tries + 1))]);   // messages:send-queued tries again

                return;
            }
            $this->markFailed->handle($message, "the email failed: {$error->getMessage()}");
        } catch (Throwable $failure) {
            report($failure);
            $this->markFailed->handle($message, 'the email failed to send');
        }
    }
}
