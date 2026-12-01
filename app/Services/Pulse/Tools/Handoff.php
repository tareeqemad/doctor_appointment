<?php

namespace App\Services\Pulse\Tools;

use App\Actions\Agent\HandOffToClinic;
use App\Enums\HandoffMode;
use App\Enums\HandoffReason;
use App\Models\AgentConversation;
use App\Models\AgentEscalationRule;
use App\Services\Pulse\Schema\Param;
use App\Services\Pulse\ToolDenied;
use Illuminate\Support\Str;

/** Someone at the clinic takes over (HandOffToClinic): a task in their inbox; a crisis is stat and texts the clinician. */
class Handoff extends Tool
{
    public function __construct(private HandOffToClinic $handOff) {}

    public function description(): string
    {
        return 'Hand the caller to the clinic: they call back. Use it whenever a rule says so, when the caller asks for a person, or when you can\'t help. Always get the number to call back, and their name if they give it.';
    }

    public function parameters(): array
    {
        return [
            Param::oneOf('reason', HandoffReason::class)->required(),
            Param::string('summary')->required()->max(500)->describe('What they need, in a sentence or two, for the person calling back.'),
            Param::phone('callback_phone')->describe('The number to call back, as the caller confirmed it. By text, leave it out to use the number they text from.'),
            Param::string('caller_name')->max(200)->describe('The name the caller gave, even if not verified.'),
            Param::id('rule')->describe('The safety rule that applied (from clinic_info).'),
        ];
    }

    public function changesData(): bool
    {
        return true;
    }

    public function handle(AgentConversation $conversation, array $input): array
    {
        $rule = isset($input['rule'])
            ? (AgentEscalationRule::where('ulid', $input['rule'])->whereNotNull('approved_at')->first() ?? throw new ToolDenied('unknown_rule', 'No such approved safety rule.'))
            : null;
        if (isset($input['caller_name'])) {
            $conversation->update(['caller_name' => Str::squish($input['caller_name'])]);
        }

        $result = $this->handOff->handle($conversation, HandoffReason::from($input['reason']), $input['summary'], $input['callback_phone'] ?? $conversation->reply_to, $rule);   // a text conversation: the number they text from

        return ['task' => $result['task']->ulid, 'mode' => HandoffMode::Callback->value, 'clinician_alerted' => $result['clinician_alerted']];
    }
}
