<?php

namespace App\Actions\Messages;

use App\Actions\Agent\TextWithPulse;
use App\Enums\Channel;
use App\Enums\Direction;
use App\Enums\MessageAuthor;
use App\Enums\MessageStatus;
use App\Enums\TextKeyword;
use App\Jobs\AnswerTextWithPulse;
use App\Jobs\ReadTextForCrisis;
use App\Models\Organization;
use App\Models\OrganizationPhoneNumber;
use App\Models\OrganizationSettings;
use App\Models\PatientContact;
use App\Models\PatientMessage;
use App\Models\PatientPhone;
use App\Services\Sms\InboundText;
use App\Services\SmsService;
use App\Support\BlindIndex;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A text a patient sent to one of the clinic's numbers (the current clinic). Kept, encrypted, in their
 * file (with no patient when the number is on no chart, or on several: a family phone), then:
 *
 *  - STOP / START (TextKeyword): the number stops or starts taking texts (ChangeTextConsent); HELP:
 *    who is texting and how to reach a person. One confirmation each, unless the provider sends its
 *    own (services.sms.provider_answers_keywords).
 *  - Anything else goes to Pulse when it answers the clinic's texts (TextWithPulse::isOn), answered
 *    off the webhook; unless a person is already texting with them on an open task: then to that
 *    person, as a text with no person yet does (TextToInbox, the clinic's reply on a new task) and
 *    still read for a crisis.
 *
 * A provider retrying the same post finds the text already kept.
 */
class ReceiveText
{
    public function __construct(
        private SmsService $sms,
        private TextWithPulse $pulse,
        private TextToInbox $toInbox,
        private ChangeTextConsent $changeConsent,
    ) {}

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
            // a number on no client's chart may be a guardian's: their reply is about the client they're a guardian of
            $guardians = $phones->isEmpty() ? PatientContact::query()->where('phone_hash', $numberHash)->where('is_guardian', true)->whereHas('patient')->get() : new Collection;
            $patientIds = $phones->isNotEmpty() ? $phones->pluck('patient_id')->unique() : $guardians->pluck('patient_id')->unique();
            $patientId = $patientIds->count() === 1 ? $patientIds->first() : null;
            $guardian = $patientId !== null && $guardians->count() === 1 ? $guardians->first() : null;

            $keyword = TextKeyword::in($text->body);
            $personTask = TextToInbox::openTaskOf($numberHash, $patientId);
            $toPulse = $keyword === null && $this->pulse->isOn() && ! ($personTask !== null && TextToInbox::personIsTexting($personTask));
            $conversation = $toPulse ? $this->pulse->conversationFor($text, $numberHash) : null;
            $inbox = $keyword === null && ! $toPulse ? $this->toInbox->handle($text, $numberHash, $patientId) : null;

            $message = PatientMessage::create([
                'patient_id' => $patientId,
                'patient_contact_id' => $guardian?->id,
                'task_id' => $inbox['task']->id ?? null,
                'agent_conversation_id' => $conversation?->id,
                'direction' => Direction::Inbound,
                'channel' => Channel::Sms,
                'author_type' => MessageAuthor::Patient,
                'body' => $text->body,
                'status' => MessageStatus::Received,
                'external_message_id' => $text->providerId,
                'sent_at' => now(),
                'triaged_at' => $keyword !== null ? now() : null,   // a keyword: nothing to read
            ]);

            match ($keyword) {
                TextKeyword::Stop => $this->stop($text, $phones, $guardians, $message),
                TextKeyword::Start => $this->start($text, $phones, $guardians, $message),
                TextKeyword::Help => $this->answerKeyword($text, $this->helpText($text)),
                null => null,
            };
            if ($conversation !== null) {
                AnswerTextWithPulse::dispatch(tenant_id(), $conversation->id);   // once this is saved
            }
            if ($inbox !== null) {
                ReadTextForCrisis::dispatch(tenant_id(), $message->id);   // a person answers: still read for a crisis now
                if ($inbox['is_new']) {
                    $this->clinicReply($text);
                }
            }

            return $message;
        });
    }

    /**
     * @param  Collection<int, PatientPhone>  $phones
     * @param  Collection<int, PatientContact>  $guardians
     */
    private function stop(InboundText $text, Collection $phones, Collection $guardians, PatientMessage $message): void
    {
        $this->changeConsent->handle($phones, $message, false);
        $this->changeConsent->guardians($guardians, false);
        $this->answerKeyword($text, "{$this->clinicName()}: you won't get any more texts from us. Reply START to get them again.");
    }

    /**
     * @param  Collection<int, PatientPhone>  $phones
     * @param  Collection<int, PatientContact>  $guardians
     */
    private function start(InboundText $text, Collection $phones, Collection $guardians, PatientMessage $message): void
    {
        $this->changeConsent->handle($phones, $message, true);
        $this->changeConsent->guardians($guardians, true);
        $this->answerKeyword($text, clinic_words("{$this->clinicName()}: you'll get texts about your :visits again. Msg & data rates may apply. Reply HELP for help, STOP to stop."));
    }

    private function helpText(InboundText $text): string
    {
        $clinicNumber = OrganizationPhoneNumber::query()->where('number', $text->to)->where('can_receive_calls', true)->value('number');
        $call = $clinicNumber ?? Organization::current()->phone;

        return clinic_words("{$this->clinicName()}: texts about your :visits.").($call ? ' Call '.phone_format($call).' to reach us.' : '').' Reply STOP to stop. If this is an emergency, call 911, or call or text 988.';
    }

    /** STOP / START / HELP are answered by us unless the provider answers them itself. */
    private function answerKeyword(InboundText $text, string $reply): void
    {
        if (! SmsService::providerAnswersKeywords()) {
            $this->reply($text, $reply);
        }
    }

    /** The clinic's reply (Settings → Patient texts) when a text starts a task: when to expect an answer, and 988 for a crisis. */
    private function clinicReply(InboundText $text): void
    {
        $reply = OrganizationSettings::current()->text_reply;
        if ($reply !== null && $reply !== '') {
            $this->reply($text, "{$this->clinicName()}: {$reply}");
        }
    }

    /** Sent to the number that texted (nothing about a patient in it); a failed reply never loses the text. */
    private function reply(InboundText $text, string $body): void
    {
        rescue(fn () => $this->sms->send(tenant_id(), $text->from, $body));
    }

    private function clinicName(): string
    {
        return Organization::current()->name;
    }
}
