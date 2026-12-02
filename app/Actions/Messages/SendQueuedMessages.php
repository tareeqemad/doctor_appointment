<?php

namespace App\Actions\Messages;

use App\Enums\MessageStatus;
use App\Jobs\DeliverQueuedMessages;
use App\Models\PatientMessage;

/**
 * Sends the current clinic's texts and emails that waited for its hours (`$politely`) and whose time
 * has come: a whole night's come due together at texts_from, so they go in batches, side by side
 * (DeliverQueuedMessages). A batch is claimed as it's queued (no time to wait for any more), so the
 * next run never sends it again.
 */
class SendQueuedMessages
{
    public const PER_BATCH = 25;

    /** @return int messages handed to a batch */
    public function handle(): int
    {
        $handled = 0;

        // patient_messages_waiting
        PatientMessage::where('status', MessageStatus::Queued)
            ->whereNotNull('send_after')
            ->where('send_after', '<=', now())
            ->select('id')
            ->chunkById(self::PER_BATCH, function ($due) use (&$handled) {
                $ids = $due->modelKeys();
                PatientMessage::whereKey($ids)->update(['send_after' => null]);
                DeliverQueuedMessages::dispatch(tenant_id(), $ids);
                $handled += count($ids);
            });

        return $handled;
    }
}
