<?php

namespace App\Actions\Messages;

use App\Enums\Channel;
use App\Enums\Direction;
use App\Enums\MessageAuthor;
use App\Enums\MessageStatus;
use App\Models\Appointment;
use App\Models\ClinicSettings;
use App\Models\Patient;
use App\Models\PatientMessage;
use App\Models\PatientPhone;
use App\Services\Sms\TextingUnavailable;
use App\Services\Sms\TwilioError;
use App\Services\SmsService;
use Throwable;

/**
 * Texts a patient on the number they allowed texts on, and keeps the message (encrypted) in their
 * file. Nothing is sent to a patient who didn't allow texts. A text carrying a secret (a one-time
 * code) is kept as `$keptAs` instead, so the file never holds the secret.
 *
 *  - `$politely`: a text the clinic sends on its own (a reminder, an answer by its rules) goes out
 *    only within its texting hours (Settings → Patient texts), in `$timezone` (the visit's location)
 *    or the clinic's; outside them it waits, queued, for messages:send-queued. A text a person (or Pulse, on a call) causes right now goes now.
 *  - `$mustReach`: a text the patient has to get (a decline, a cancellation). When it can't reach
 *    them, no number that takes texts or the send failed, a person calls instead (CallInstead).
 */
class TextPatient
{
    public function __construct(private SmsService $sms, private CallInstead $callInstead, private MarkMessageFailed $markFailed) {}

    /** @return PatientMessage|null null when the patient has no number to text */
    public function handle(Patient $patient, string $body, ?string $keptAs = null, bool $politely = false, bool $mustReach = false, ?string $timezone = null, ?Appointment $about = null): ?PatientMessage
    {
        if ($patient->reachablePhone() === null) {
            if ($mustReach) {
                $this->callInstead->handle($patient, $body, 'no number that takes texts');
            }

            return null;
        }

        $sendAt = $politely ? ClinicSettings::for($patient->organization_id)->nextTextingMoment(now(), $timezone) : now();   // the night where the patient is
        $message = PatientMessage::create([
            'organization_id' => $patient->organization_id,
            'patient_id' => $patient->id,
            'direction' => Direction::Outbound,
            'channel' => Channel::Sms,
            'author_type' => MessageAuthor::System,
            'body' => $keptAs ?? $body,
            'status' => MessageStatus::Queued,
            'send_after' => $sendAt->isFuture() ? $sendAt : null,
            'must_reach' => $mustReach,
            'appointment_id' => $about?->id,
        ]);
        $message->setRelation('patient', $patient);

        if ($message->send_after === null) {
            $this->deliver($message, $body);
        }

        return $message;
    }

    /**
     * Sends a message now (a queued one when its time comes, with the number the patient allows
     * texts on at that moment; SmsService refuses it while the clinic's texting is off). A secret is
     * never queued, so the kept body is the one to send.
     */
    public function deliver(PatientMessage $message, ?string $body = null): void
    {
        $phone = $message->patient->textablePhone();
        if ($phone === null) {
            $this->markFailed->handle($message, 'no number that takes texts');

            return;
        }

        try {
            $message->update(['external_message_id' => $this->sms->send($message->organization_id, $phone->number, $body ?? $message->body), 'status' => MessageStatus::Sent, 'sent_at' => now(), 'send_after' => null]);
        } catch (TextingUnavailable) {
            $this->markFailed->handle($message, "the clinic's texting isn't on");
        } catch (TwilioError $error) {
            if ($error->twilioCode === TwilioError::UNSUBSCRIBED) {
                // the number said STOP: no more tries, here or on any chart with it, until it says START
                PatientPhone::where('number_hash', $phone->number_hash)->get()->each->update(['can_receive_sms' => false]);
            }
            $this->markFailed->handle($message, "the text failed: {$error->getMessage()}");
        } catch (Throwable $failure) {
            report($failure);
            $this->markFailed->handle($message, 'the text failed to send');
        }
    }
}
