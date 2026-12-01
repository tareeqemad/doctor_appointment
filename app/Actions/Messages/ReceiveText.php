<?php

namespace App\Actions\Messages;

use App\Actions\Agent\HandOffToClinic;
use App\Enums\Actor;
use App\Enums\Channel;
use App\Enums\ConsentPurpose;
use App\Enums\ConsentSource;
use App\Enums\ConsentType;
use App\Enums\Direction;
use App\Enums\MessageAuthor;
use App\Enums\MessageStatus;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\ClinicPhoneNumber;
use App\Models\ClinicSettings;
use App\Models\Organization;
use App\Models\PatientMessage;
use App\Models\PatientPhone;
use App\Models\Task;
use App\Models\WorkQueue;
use App\Services\Sms\InboundText;
use App\Services\SmsService;
use App\Support\BlindIndex;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A text a patient sent to one of the clinic's numbers (the current clinic). Kept, encrypted, in their
 * file (with no patient when the number is on no chart, or on several: a family phone), then:
 *
 *  - STOP (and the other US opt-out words): no more texts to that number from this clinic, on every
 *    chart it is on, each with a recorded consent withdrawal; one confirmation.
 *  - START / UNSTOP: texts again, recorded as consent given by text (START_DISCLOSURE).
 *  - HELP / INFO: who is texting and how to reach a person.
 *  - Anything else: to the front-desk inbox. One person, one open task: added to the open call-back
 *    of the same chart or number (as HandOffToClinic does for calls), else a new call-back, and the
 *    clinic's reply (Settings → Patient texts: when to expect an answer, and 988 for a crisis).
 *
 * Only a text that is just the word counts (the industry rule: "Stop." yes, "can't stop by Monday" no).
 * When the provider answers the words itself (services.sms.provider_answers_keywords) we record the
 * choice and send nothing. A provider retrying the same post finds the text already kept.
 */
class ReceiveText
{
    public const STOP_WORDS = ['STOP', 'STOPALL', 'UNSUBSCRIBE', 'CANCEL', 'END', 'QUIT', 'REVOKE', 'OPTOUT'];

    public const START_WORDS = ['START', 'UNSTOP'];

    public const HELP_WORDS = ['HELP', 'INFO'];

    /** The wording a patient agrees to by texting START: the confirmation they get (start()). */
    public const START_DISCLOSURE = 'sms-start-2026-12';

    public function __construct(private SmsService $sms) {}

    public function handle(InboundText $text): PatientMessage
    {
        return DB::transaction(function () use ($text) {
            $numberHash = BlindIndex::phone($text->from);
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['text-from:'.tenant_id().':'.$numberHash]);   // one text from a number at a time

            $kept = PatientMessage::query()->where('external_message_id', $text->providerId)->where('direction', Direction::Inbound)->first();
            if ($kept !== null) {
                return $kept;   // the provider sent it again
            }

            $phones = PatientPhone::query()->where('number_hash', $numberHash)->whereHas('patient')->with('patient')->get();
            $patientIds = $phones->pluck('patient_id')->unique();
            $message = PatientMessage::create([
                'patient_id' => $patientIds->count() === 1 ? $patientIds->first() : null,
                'direction' => Direction::Inbound,
                'channel' => Channel::Sms,
                'author_type' => MessageAuthor::Patient,
                'body' => $text->body,
                'status' => MessageStatus::Received,
                'external_message_id' => $text->providerId,
                'sent_at' => now(),
            ]);

            $word = self::keyword($text->body);
            match (true) {
                in_array($word, self::STOP_WORDS, true) => $this->stop($text, $phones, $message),
                in_array($word, self::START_WORDS, true) => $this->start($text, $phones, $message),
                in_array($word, self::HELP_WORDS, true) => $this->answerKeyword($text, $this->helpText($text)),
                default => $this->toInbox($text, $numberHash, $message),
            };

            return $message;
        });
    }

    /** The word a text is, if it is just one: "Stop." → STOP, "opt out" → OPTOUT; else null. */
    public static function keyword(string $body): ?string
    {
        $letters = preg_replace('/[^A-Z]/', '', Str::upper($body)) ?? '';
        $words = preg_split('/\s+/', trim($body)) ?: [];

        return $letters !== '' && count($words) <= 2 ? $letters : null;
    }

    /** @param  Collection<int, PatientPhone>  $phones */
    private function stop(InboundText $text, Collection $phones, PatientMessage $message): void
    {
        $this->setTexts($phones, $message, false);
        $this->answerKeyword($text, "{$this->clinicName()}: you won't get any more texts from us. Reply START to get them again.");
    }

    /** @param  Collection<int, PatientPhone>  $phones */
    private function start(InboundText $text, Collection $phones, PatientMessage $message): void
    {
        $this->setTexts($phones, $message, true);
        $this->answerKeyword($text, "{$this->clinicName()}: you'll get texts about your visits again. Msg & data rates may apply. Reply HELP for help, STOP to stop.");
    }

    /**
     * Every chart this number is on: it takes texts or not, and the patient's choice is recorded (the
     * text they sent is the evidence). Saved one by one, so each change is in the audit trail.
     *
     * @param  Collection<int, PatientPhone>  $phones
     */
    private function setTexts(Collection $phones, PatientMessage $message, bool $takesTexts): void
    {
        foreach ($phones as $phone) {
            $phone->update(['can_receive_sms' => $takesTexts]);
        }
        foreach ($phones->unique('patient_id') as $phone) {
            $phone->patient->consents()->create([
                'consent_type' => ConsentType::Sms,
                'purpose' => ConsentPurpose::Appointment,
                'is_granted' => $takesTexts,
                'disclosure_version' => $takesTexts ? self::START_DISCLOSURE : null,
                'source' => ConsentSource::SmsReply,
                'decided_at' => now(),
                'evidence_patient_message_id' => $message->id,
            ]);
        }
    }

    private function helpText(InboundText $text): string
    {
        $clinicNumber = ClinicPhoneNumber::query()->where('number', $text->to)->where('can_receive_calls', true)->value('number');
        $call = $clinicNumber ?? Organization::current()->phone;

        return "{$this->clinicName()}: texts about your visits.".($call ? ' Call '.phone_format($call).' to reach us.' : '').' Reply STOP to stop. If this is an emergency, call 911, or call or text 988.';
    }

    /** STOP / START / HELP are answered by us unless the provider answers them itself. */
    private function answerKeyword(InboundText $text, string $reply): void
    {
        if (! config('services.sms.provider_answers_keywords')) {
            $this->reply($text, $reply);
        }
    }

    /** One person, one open task: the text joins their open call-back, or starts one (and gets the clinic's reply). */
    private function toInbox(InboundText $text, string $numberHash, PatientMessage $message): void
    {
        $task = Task::query()
            ->whereIn('task_type', [TaskType::Callback, TaskType::AgentHandoff])
            ->open()
            ->where('created_at', '>=', now()->subDays(HandOffToClinic::SAME_CALLER_DAYS))
            ->where(fn ($q) => $q
                ->where('callback_phone_hash', $numberHash)
                ->when($message->patient_id, fn ($q, $id) => $q->orWhere('patient_id', $id)))
            ->orderByDesc('id')
            ->first();

        if ($task !== null) {
            $wasWaiting = $task->status === TaskStatus::Waiting;
            $task->update(array_filter([
                'status' => $wasWaiting ? TaskStatus::Open : null,
                'due_at' => $wasWaiting ? now() : null,
            ]));
            $task->comments()->create(['body' => "Texted: {$text->body}"]);

            return;
        }

        $task = Task::create([
            'task_type' => TaskType::Callback,
            'work_queue_id' => WorkQueue::frontDesk()->id,
            'patient_id' => $message->patient_id,
            'title' => 'Texted the clinic',
            'callback_phone' => $text->from,
            'callback_phone_hash' => $numberHash,
            'status' => TaskStatus::Open,
            'priority' => TaskPriority::Normal,
            'due_at' => now()->addHours(HandOffToClinic::CALLBACK_WITHIN_HOURS),
            'created_by_type' => Actor::System,
        ]);
        $task->comments()->create(['body' => "Texted: {$text->body}"]);

        $reply = ClinicSettings::current()->text_reply;
        if ($reply !== null && $reply !== '') {
            $this->reply($text, "{$this->clinicName()}: {$reply}");
        }
    }

    /** Sent to the number that texted (nothing about a patient in it); a failed reply never loses the text. */
    private function reply(InboundText $text, string $body): void
    {
        rescue(fn () => $this->sms->send($text->from, $body));
    }

    private function clinicName(): string
    {
        return Organization::current()->name;
    }
}
