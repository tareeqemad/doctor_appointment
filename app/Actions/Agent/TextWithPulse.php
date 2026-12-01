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
use App\Enums\Speaker;
use App\Http\Responses\ApiError;
use App\Models\AgentConversation;
use App\Models\AgentEscalationRule;
use App\Models\AgentMessage;
use App\Models\ClinicPhoneNumber;
use App\Models\ClinicSettings;
use App\Models\Organization;
use App\Models\PatientMessage;
use App\Services\Pulse\PulseModel;
use App\Services\Sms\InboundText;
use App\Services\SmsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Pulse answers patients by text, inside Vistora: the same tools and rules as on a call (Tools\*, run
 * by RunAgentTool), the same safety rules (a crisis is a red-flag handoff), the model behind it
 * PulseModel. One conversation per number while it is active (IDLE_HOURS).
 *
 * A text joins the transcript only when Pulse reads it: texts that come while Pulse is answering
 * are read on its next turn, never placed before an answer that didn't see them. Each model turn is
 * kept as the model sent it (agent_messages.blocks) and replayed unchanged.
 *
 * Whatever goes wrong (the model fails or declines, too many tool rounds, the reply can't be sent),
 * the patient is handed to a person (HandOffToClinic, tool_error) and gets the clinic's reply.
 */
class TextWithPulse
{
    /** A text after this long without one starts a new conversation. */
    public const IDLE_HOURS = 24;

    /** Model turns for one answer before a person takes over (each tool round is a turn). */
    public const MAX_TURNS = 10;

    /** What Pulse is and how it texts: the same for every clinic (cached). */
    private const INSTRUCTIONS = <<<'TEXT'
        You are Pulse, a clinic's receptionist, answering patients by text message (SMS). The clinic, its locations, the visits you may book and its safety rules follow.

        How you text:
        - Plain text only, no markdown. Keep each reply short (under 300 characters when you can) and ask one thing at a time. Write in the language the patient writes in.
        - Each patient text starts with the time it came, in brackets, in the clinic's time. Use it for "today", "tomorrow" and "next Tuesday".
        - In the tools, "the caller" is the person texting. The tools already know the number they text from.

        What you do:
        - Before you say anything about a patient or a visit, check who is texting with verify_identity (name and date of birth). If it says code_required, use send_code (it texts a code to the phone on their chart), ask them to reply with the code, then check_code.
        - To book: find_slots, then hold_slot for the time they pick, then confirm_hold once they say yes. When a booking waits for the clinic's approval, tell them it is a request and that they will get a text with the answer.
        - Only say what the tools return or the clinic's details say. Never make up times, prices or policies, and give no medical advice.
        - When you can't help, when they ask for a person, or when a tool says so, use handoff (leave callback_phone out: the number they text from is used), and tell them someone from the clinic will get back to them.

        Safety comes first:
        - If a text matches one of the clinic's safety rules, follow that rule's script and use handoff with reason red_flag and that rule, right away. If someone may be in danger, tell them to call 911, or call or text 988.
        TEXT;

    public function __construct(
        private PulseModel $model,
        private RunAgentTool $runTool,
        private SmsService $sms,
        private HandOffToClinic $handOff,
    ) {}

    /** Pulse answers this clinic's texts: the clinic turned it on, a clinician approved every crisis rule, and the model has a key. */
    public function isOn(): bool
    {
        return ClinicSettings::current()->pulse_answers_texts && $this->model->isConfigured() && AgentEscalationRule::crisisRulesApproved();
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

        $number = ClinicPhoneNumber::query()->where('number', $text->to)->first();

        return AgentConversation::create([
            'channel' => Channel::Sms,
            'direction' => Direction::Inbound,
            'caller_phone_hash' => $numberHash,
            'reply_to' => $text->from,
            'clinic_phone_number_id' => $number?->id,
            'location_id' => $number?->location_id,
            'status' => ConversationStatus::Active,
            'llm_model' => config('services.anthropic.model'),
        ]);
    }

    /**
     * Answers what the patient texted, turn by turn, until Pulse has replied to every text (one
     * conversation at a time: a second worker waits, then finds nothing left to answer).
     */
    public function answer(AgentConversation $conversation): void
    {
        $lock = 'pulse-text:'.tenant_id().':'.$conversation->id;
        DB::select('SELECT pg_advisory_lock(hashtextextended(?, 0))', [$lock]);

        try {
            for ($turn = 0; $turn < self::MAX_TURNS; $turn++) {
                $this->readNewTexts($conversation);
                $messages = $this->history($conversation);
                if ($messages === [] || end($messages)['role'] !== 'user') {
                    return;   // every text has its answer
                }

                $response = $this->model->respond($this->system($conversation), $this->tools(), $messages);
                $said = $this->keepTurn($conversation, $response);

                if ($response->stopReason === 'tool_use') {
                    $this->runTools($conversation, $response);

                    continue;
                }
                if (! in_array($response->stopReason, ['end_turn', 'stop_sequence'], true) || $said === '') {
                    $this->handToPerson($conversation, "Pulse couldn't finish an answer ({$response->stopReason}).");

                    return;
                }
                $this->sms->send($conversation->reply_to, $said);
            }

            $this->handToPerson($conversation, 'Pulse took too many steps to answer.');
        } catch (Throwable $failure) {
            report($failure);
            $this->handToPerson($conversation, "Pulse couldn't answer a text.");
        } finally {
            DB::select('SELECT pg_advisory_unlock(hashtextextended(?, 0))', [$lock]);
        }
    }

    /** Texts that came for this conversation join the transcript now, in the order they came. */
    private function readNewTexts(AgentConversation $conversation): void
    {
        PatientMessage::query()->toTriage()->where('agent_conversation_id', $conversation->id)->orderBy('id')->get()
            ->each(function (PatientMessage $text) use ($conversation) {
                DB::transaction(function () use ($text, $conversation) {
                    $conversation->messages()->create(['speaker' => Speaker::Patient, 'content' => $text->body]);
                    $text->update(['triaged_at' => now()]);
                });
            });
    }

    /**
     * The transcript as the model's messages: patient texts (with when they came), Pulse's turns as it
     * sent them, tool results. Rows of the same side next to each other are one message (tool results
     * first, then texts that came meanwhile).
     *
     * @return list<array{role: string, content: list<array<string, mixed>>}>
     */
    private function history(AgentConversation $conversation): array
    {
        $zone = $this->timezone($conversation);
        $messages = [];

        foreach ($conversation->messages()->orderBy('id')->get() as $row) {
            /** @var AgentMessage $row */
            [$role, $blocks] = match ($row->speaker) {
                Speaker::Agent => ['assistant', $row->blocks ?? [['type' => 'text', 'text' => $row->content]]],
                Speaker::System => ['user', $row->blocks ?? []],
                default => ['user', [['type' => 'text', 'text' => '['.$row->created_at->setTimezone($zone)->format('D M j, g:i A').'] '.$row->content]]],
            };
            if ($messages !== [] && end($messages)['role'] === $role) {
                $messages[array_key_last($messages)]['content'] = [...end($messages)['content'], ...$blocks];
            } else {
                $messages[] = ['role' => $role, 'content' => $blocks];
            }
        }

        return $messages;
    }

    /** Pulse's turn, kept exactly as the model sent it; returns what it said. */
    private function keepTurn(AgentConversation $conversation, BetaMessage $response): string
    {
        $said = collect($response->content)->filter(fn ($block) => $block->type === 'text')->map(fn ($block) => trim($block->text))->filter()->implode("\n");
        $conversation->messages()->create([
            'speaker' => Speaker::Agent,
            'content' => $said,
            'blocks' => json_decode((string) json_encode($response->content), true),
        ]);

        return $said;
    }

    /** Every tool Pulse asked for, run and logged; a denial or a failure goes back to Pulse as an error it can explain. */
    private function runTools(AgentConversation $conversation, BetaMessage $response): void
    {
        $results = collect($response->content)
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

        $conversation->messages()->create(['speaker' => Speaker::System, 'content' => '', 'blocks' => $results]);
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

            $reply = ClinicSettings::current()->text_reply;
            if ($reply !== null && $reply !== '') {
                $this->sms->send($conversation->reply_to, Organization::current()->name.": {$reply}");
            }
        });
    }

    /**
     * What Pulse knows before the conversation: how it texts (the same for every clinic), then the
     * clinic's details and safety rules (clinic_info). Cached together: both change rarely.
     *
     * @return list<array<string, mixed>>
     */
    private function system(AgentConversation $conversation): array
    {
        $clinic = AgentTool::ClinicInfo->tool()->handle($conversation, []);

        return [
            ['type' => 'text', 'text' => self::INSTRUCTIONS],
            ['type' => 'text', 'text' => "The clinic (clinic_info):\n".json_encode($clinic, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 'cache_control' => ['type' => 'ephemeral']],
        ];
    }

    /** @return list<array<string, mixed>> Pulse's tools as the model is given them (clinic_info is already in the system prompt) */
    private function tools(): array
    {
        return collect(AgentTool::cases())
            ->reject(fn (AgentTool $name) => $name === AgentTool::ClinicInfo)
            ->map(fn (AgentTool $name) => ['name' => $name->value, 'description' => $name->tool()->description(), 'input_schema' => $name->tool()->inputSchema()])
            ->values()
            ->all();
    }

    private function timezone(AgentConversation $conversation): string
    {
        return $conversation->location?->timezone ?? Organization::current()->timezone;
    }
}
