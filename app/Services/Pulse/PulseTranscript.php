<?php

namespace App\Services\Pulse;

use Anthropic\Beta\Messages\BetaMessage;
use App\Enums\Speaker;
use App\Models\AgentConversation;
use App\Models\AgentMessage;
use App\Models\Organization;
use App\Models\PatientMessage;
use Illuminate\Support\Facades\DB;

/**
 * A text conversation with Pulse as the model reads it, kept in agent_messages:
 *  - a patient's text joins it only when Pulse reads it (readNewTexts), so texts that came while
 *    Pulse was answering are read on its next turn, never placed before an answer that didn't see them;
 *  - Pulse's turns are kept exactly as the model sent them (blocks) and replayed unchanged;
 *  - tool results are their own rows (speaker system), shown to nobody but the model.
 */
class PulseTranscript
{
    /** Texts that came for the conversation join it now, in the order they came. */
    public function readNewTexts(AgentConversation $conversation): void
    {
        PatientMessage::query()->toTriage()->where('agent_conversation_id', $conversation->id)->orderBy('id')->get()
            ->each(fn (PatientMessage $text) => DB::transaction(function () use ($text, $conversation) {
                $conversation->messages()->create(['speaker' => Speaker::Patient, 'content' => $text->body]);
                $text->update(['triaged_at' => now()]);
            }));
    }

    /**
     * The model's messages: patient texts (with when they came, in the clinic's time), Pulse's turns,
     * tool results. Rows of the same side next to each other are one message (tool results first,
     * then texts that came meanwhile).
     *
     * @return list<array{role: string, content: list<array<string, mixed>>}>
     */
    public function messages(AgentConversation $conversation): array
    {
        $zone = $conversation->location?->timezone ?? Organization::current()->timezone;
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

    /** Every text has its answer: the last thing in the conversation is Pulse's. */
    public function isAnswered(array $messages): bool
    {
        return $messages === [] || end($messages)['role'] !== 'user';
    }

    /** Pulse's turn, kept exactly as the model sent it; returns what it said (its text, for the patient). */
    public function keepTurn(AgentConversation $conversation, BetaMessage $turn): string
    {
        $said = collect($turn->content)->filter(fn ($block) => $block->type === 'text')->map(fn ($block) => trim($block->text))->filter()->implode("\n");
        $conversation->messages()->create([
            'speaker' => Speaker::Agent,
            'content' => $said,
            'blocks' => json_decode((string) json_encode($turn->content), true),
        ]);

        return $said;
    }

    /** @param  list<array<string, mixed>>  $results  tool_result blocks, one per tool Pulse asked for */
    public function keepToolResults(AgentConversation $conversation, array $results): void
    {
        $conversation->messages()->create(['speaker' => Speaker::System, 'content' => '', 'blocks' => $results]);
    }
}
