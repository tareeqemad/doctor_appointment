<?php

namespace App\Actions\Messages;

use App\Enums\Channel;
use App\Enums\MessageStatus;
use App\Models\PatientMessage;

/** Sends the current clinic's texts and emails that waited for its hours (`$politely`) and whose time has come. */
class SendQueuedMessages
{
    public function __construct(private TextPatient $textPatient, private EmailPatient $emailPatient) {}

    /** @return int messages handled */
    public function handle(): int
    {
        $handled = 0;

        // patient_messages_waiting; in batches, since a whole night's messages come due together at texts_from
        PatientMessage::with('patient', 'appointment')
            ->where('status', MessageStatus::Queued)
            ->whereNotNull('send_after')
            ->where('send_after', '<=', now())
            ->chunkById(200, function ($due) use (&$handled) {
                foreach ($due as $message) {
                    $message->channel === Channel::Email ? $this->emailPatient->deliver($message) : $this->textPatient->deliver($message);
                    $handled++;
                }
            });

        return $handled;
    }
}
