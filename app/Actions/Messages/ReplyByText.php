<?php

namespace App\Actions\Messages;

use App\Enums\Channel;
use App\Enums\ConversationOutcome;
use App\Enums\ConversationStatus;
use App\Enums\Direction;
use App\Enums\MessageAuthor;
use App\Enums\MessageStatus;
use App\Enums\TaskStatus;
use App\Models\AgentConversation;
use App\Models\ClinicMessagingAccount;
use App\Models\Organization;
use App\Models\PatientMessage;
use App\Models\Task;
use App\Services\Sms\TwilioError;
use App\Services\SmsService;
use App\Support\BlindIndex;
use Illuminate\Validation\ValidationException;

/**
 * A person answers a patient's text from the inbox: a text to the number on the task, signed with the
 * clinic's name and kept in the task's thread (and the patient's file when the chart is linked).
 *
 * The person takes over: an open conversation Pulse has with that number ends, and the patient's next
 * texts come to this task (ReceiveText, TextToInbox::personIsTexting). A number that texted STOP gets
 * nothing until it texts START.
 */
class ReplyByText
{
    public function __construct(private SmsService $sms) {}

    /** Why a person can't text this task's number now, or null when they can. */
    public static function whyNot(Task $task): ?string
    {
        return match (true) {
            $task->status === TaskStatus::Done => 'This is done.',
            $task->callback_phone === null => 'There is no number to text.',
            ! ClinicMessagingAccount::canText($task->organization_id) => "The clinic's texting isn't on (Settings → Texting). Call them instead.",
            ChangeTextConsent::stoppedByText($task->callback_phone_hash ?? BlindIndex::phone($task->callback_phone)) => 'They texted STOP: no texts until they text START. Call them instead.',
            default => null,
        };
    }

    public function handle(Task $task, string $body): PatientMessage
    {
        if (($why = self::whyNot($task)) !== null) {
            throw ValidationException::withMessages(['body' => $why]);
        }

        try {
            $providerId = $this->sms->send($task->callback_phone, Organization::current()->name.': '.trim($body));
        } catch (TwilioError $error) {
            throw ValidationException::withMessages(['body' => "The text didn't go: {$error->getMessage()}"]);
        }
        $reply = PatientMessage::create([
            'patient_id' => $task->patient_id,
            'task_id' => $task->id,
            'direction' => Direction::Outbound,
            'channel' => Channel::Sms,
            'author_type' => MessageAuthor::Staff,
            'body' => trim($body),
            'status' => MessageStatus::Sent,
            'external_message_id' => $providerId,
            'sent_at' => now(),
        ]);

        AgentConversation::query()
            ->where('channel', Channel::Sms)
            ->where('status', ConversationStatus::Active)
            ->where('caller_phone_hash', $task->callback_phone_hash ?? BlindIndex::phone($task->callback_phone))
            ->get()
            ->each->update(['status' => ConversationStatus::Ended, 'outcome' => ConversationOutcome::HandedOff, 'ended_at' => now()]);

        return $reply;
    }
}
