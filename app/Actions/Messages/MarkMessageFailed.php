<?php

namespace App\Actions\Messages;

use App\Enums\MessageStatus;
use App\Models\PatientMessage;

/**
 * A text or email that didn't go, or that its provider says didn't arrive: marked failed, and when it
 * had to reach them (a decline, a cancellation), a person calls instead (CallInstead).
 */
class MarkMessageFailed
{
    public function __construct(private CallInstead $callInstead) {}

    public function handle(PatientMessage $message, string $why): void
    {
        $message->update(['status' => MessageStatus::Failed, 'send_after' => null]);

        if ($message->must_reach) {
            $this->callInstead->handle($message->patient, $message->body, $why);
        }
    }
}
