<?php

namespace App\Actions\Messages;

use App\Enums\MessageStatus;
use App\Models\PatientMessage;

/** Sends the current clinic's texts that waited for its texting hours (TextPatient, `$politely`) and whose time has come. */
class SendQueuedTexts
{
    public function __construct(private TextPatient $textPatient) {}

    /** @return int texts handled */
    public function handle(): int
    {
        $handled = 0;

        // patient_messages_waiting; in batches, since a whole night's texts come due together at texts_from
        PatientMessage::with('patient')
            ->where('status', MessageStatus::Queued)
            ->whereNotNull('send_after')
            ->where('send_after', '<=', now())
            ->chunkById(200, function ($due) use (&$handled) {
                foreach ($due as $message) {
                    $this->textPatient->deliver($message);
                    $handled++;
                }
            });

        return $handled;
    }
}
