<?php

namespace App\Actions\Agent;

use Anthropic\Beta\Messages\BetaMessage;
use Anthropic\Beta\Messages\BetaToolUseBlock;
use App\Enums\AgentTool;
use App\Enums\Channel;
use App\Enums\ConversationOutcome;
use App\Enums\ConversationStatus;
use App\Enums\Direction;
use App\Enums\HandoffReason;
use App\Http\Responses\ApiError;
use App\Models\AgentConversation;
use App\Models\AgentEscalationRule;
use App\Models\Organization;
use App\Models\OrganizationPhoneNumber;
use App\Models\OrganizationSettings;
use App\Services\Pulse\PulseModel;
use App\Services\Pulse\PulseTextPrompt;
use App\Services\Pulse\PulseTranscript;
use App\Services\Sms\InboundText;
use App\Services\SmsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Pulse answers patients by text, inside Vistora: the same tools and safety rules as on a call (run
 * by RunAgentTool, logged the same way), one conversation per number while it is active
 * (IDLE_HOURS). What the model is given: PulseTextPrompt; what it has said and read: PulseTranscript.
 *
 * Whatever goes wrong (the model fails or declines, too many turns, the reply can't be sent), the
 * patient is handed to a person (HandOffToClinic, tool_error) and gets the clinic's reply.
 */
class TextWithPulse
{
    /** A text after this long without one starts a new conversation. */
    public const IDLE_HOURS = 24;

    /** Model turns for one answer before a person takes over (each tool round is a turn). */
    public const MAX_TURNS = 10;

    public function __construct(
        private PulseModel $model,
        private PulseTextPrompt $prompt,
        private PulseTranscript $transcript,
        private RunAgentTool $runTool,
        private SmsService $sms,
        private HandOffToClinic $handOff,
    ) {}

    /** Pulse answers this clinic's texts: the clinic turned it on, a clinician approved every crisis rule, and the model has a key. */
    public function isOn(): bool
    {
        return OrganizationSettings::current()->pulse_answers_texts && $this->model->isConfigured() && AgentEscalationRule::crisisRulesApproved();
    }

    /** The number's active text conversation, or a new one (an idle one ends first). */
    public function conversationFor(InboundText $text, string $numberHash): AgentConversation
    {
        $active = AgentConversation::query()
            ->where('channel', Channel::Sms)
            ->where('status', ConversationStatus::Active)
            ->where('caller_phone_hash', $numberHash)
            ->latest('id')
            ->first();
        if ($active !== null) {
            $lastActivity = $active->messages()->max('created_at') ?? $active->created_at;
            if (now()->subHours(self::IDLE_HOURS)->lt($lastActivity)) {
                return $active;
            }
            $active->update(['status' => ConversationStatus::Ended, 'outcome' => $active->outcome ?? ConversationOutcome::Answered, 'ended_at' => now()]);
        }

        $number = OrganizationPhoneNumber::query()->where('number', $text->to)->first();

        return AgentConversation::create([
            'channel' => Channel::Sms,
            'direction' => Direction::Inbound,
            'caller_phone_hash' => $numberHash,
            'reply_to' => $text->from,
            'organization_phone_number_id' => $number?->id,
            'location_id' => $number?->location_id,
            'status' => ConversationStatus::Active,
            'llm_model' => config('services.anthropic.model'),
        ]);
    }

    /**
     * Answers what the patient texted, turn by turn, until every text has its answer. One worker per
     * conversation: a second one waits, then finds nothing left to answer.
     */
    public function answer(AgentConversation $conversation): void
    {
        $lock = 'pulse-text:'.tenant_id().':'.$conversation->id;
        DB::select('SELECT pg_advisory_lock(hashtextextended(?, 0))', [$lock]);

        try {
            for ($turn = 0; $turn < self::MAX_TURNS; $turn++) {
                $this->transcript->readNewTexts($conversation);
                $messages = $this->transcript->messages($conversation);
                if ($this->transcript->isAnswered($messages)) {
                    return;
                }

                $response = $this->model->respond($this->prompt->system($conversation), $this->prompt->tools(), $messages);
                $said = $this->transcript->keepTurn($conversation, $response);

                if ($response->stopReason === 'tool_use') {
                    $this->transcript->keepToolResults($conversation, $this->runTools($conversation, $response));

                    continue;
                }
                if (! in_array($response->stopReason, ['end_turn', 'stop_sequence'], true) || $said === '') {
                    $this->handToPerson($conversation, "Pulse couldn't finish an answer ({$response->stopReason}).");

                    return;
                }
                $this->sms->send($conversation->organization_id, $conversation->reply_to, $said);
            }

            $this->handToPerson($conversation, 'Pulse took too many steps to answer.');
        } catch (Throwable $failure) {
            report($failure);
            $this->handToPerson($conversation, "Pulse couldn't answer a text.");
        } finally {
            DB::select('SELECT pg_advisory_unlock(hashtextextended(?, 0))', [$lock]);
        }
    }

    /**
     * Every tool Pulse asked for, run and logged; a denial or a failure goes back as an error it can explain.
     *
     * @return list<array<string, mixed>> tool_result blocks
     */
    private function runTools(AgentConversation $conversation, BetaMessage $response): array
    {
        return collect($response->content)
            ->filter(fn ($block) => $block instanceof BetaToolUseBlock)
            ->map(function (BetaToolUseBlock $call) use ($conversation) {
                $tool = AgentTool::tryFrom($call->name);
                try {
                    $result = $tool === null
                        ? ['error' => ['code' => 'unknown_tool', 'message' => "There is no tool '{$call->name}'."]]
                        : $this->runTool->handle($conversation->fresh(), $tool, (array) $call->input, null, app(Request::class));
                    $failed = $tool === null;
                } catch (Throwable $failure) {
                    if (! RunAgentTool::isDenial($failure)) {
                        report($failure);
                    }
                    $result = ['error' => ApiError::payload($failure, app(Request::class))];
                    $failed = true;
                }

                return ['type' => 'tool_result', 'tool_use_id' => $call->id, 'content' => (string) json_encode($result), 'is_error' => $failed];
            })
            ->values()
            ->all();
    }

    /**
     * A person takes over: a call-back task (joined to the patient's open one), the conversation ends,
     * and the patient gets the clinic's reply so they aren't left waiting.
     */
    private function handToPerson(AgentConversation $conversation, string $why): void
    {
        rescue(function () use ($conversation, $why) {
            $conversation->refresh();
            $this->handOff->handle($conversation, HandoffReason::ToolError, "{$why} Read the text conversation and get back to them.", $conversation->reply_to, null);
            $conversation->update(['status' => ConversationStatus::Ended, 'outcome' => ConversationOutcome::HandedOff, 'ended_at' => now()]);

            $reply = OrganizationSettings::current()->text_reply;
            if ($reply !== null && $reply !== '') {
                $this->sms->send($conversation->organization_id, $conversation->reply_to, Organization::current()->name.": {$reply}");
            }
        });
    }
}
