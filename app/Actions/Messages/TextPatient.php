<?php

namespace App\Actions\Messages;

use App\Enums\Channel;
use App\Enums\Direction;
use App\Enums\MessageAuthor;
use App\Enums\MessageStatus;
use App\Models\Patient;
use App\Models\PatientMessage;
use App\Services\SmsService;
use Throwable;

/**
 * Texts a patient on the number they allowed texts on, and keeps the message (encrypted) in their
 * file. Nothing is sent to a patient who didn't allow texts. A text carrying a secret (a one-time
 * code) is kept as `$keptAs` instead, so the file never holds the secret.
 */
class TextPatient
{
    public function __construct(private SmsService $sms) {}

    /** @return PatientMessage|null null when the patient has no number to text */
    public function handle(Patient $patient, string $body, ?string $keptAs = null): ?PatientMessage
    {
        $phone = $patient->textablePhone();
        if ($phone === null) {
            return null;
        }

        $message = PatientMessage::create([
            'organization_id' => $patient->organization_id,
            'patient_id' => $patient->id,
            'direction' => Direction::Outbound,
            'channel' => Channel::Sms,
            'author_type' => MessageAuthor::System,
            'body' => $keptAs ?? $body,
            'status' => MessageStatus::Queued,
        ]);

        try {
            $message->update(['external_message_id' => $this->sms->send($phone->number, $body), 'status' => MessageStatus::Sent, 'sent_at' => now()]);
        } catch (Throwable $failure) {
            report($failure);
            $message->update(['status' => MessageStatus::Failed]);
        }

        return $message;
    }
}
