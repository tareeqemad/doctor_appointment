<?php

namespace App\Actions\Messages;

use App\Enums\Direction;
use App\Enums\MessageStatus;
use App\Models\PatientMessage;
use App\Services\Sms\DeliveryReport;
use Illuminate\Support\Facades\DB;

/**
 * The provider's word on a text we sent (the current clinic's): delivered, or not, and then it is a
 * failed text like any other (MarkMessageFailed: a person calls when it had to reach them). A text
 * still on its way changes nothing, and a late or repeated report never undoes the final word.
 */
class RecordDeliveryReport
{
    public function __construct(private MarkMessageFailed $markFailed) {}

    public function handle(DeliveryReport $report): void
    {
        if ($report->delivered === null) {
            return;
        }

        DB::transaction(function () use ($report) {
            $message = PatientMessage::query()
                ->where('external_message_id', $report->providerId)
                ->where('direction', Direction::Outbound)
                ->where('status', MessageStatus::Sent)
                ->lockForUpdate()
                ->first();
            if ($message === null) {
                return;   // already delivered or failed
            }

            if ($report->delivered) {
                $message->update(['status' => MessageStatus::Delivered]);
            } else {
                $this->markFailed->handle($message, $report->reason ? "the text wasn't delivered: {$report->reason}" : "the text wasn't delivered");
            }
        });
    }
}
