<?php

namespace App\Services\Pulse;

use Anthropic\Beta\Messages\BetaMessage;
use Anthropic\Client;
use RuntimeException;

/**
 * The model behind Pulse inside Vistora (services.anthropic): one request, one answer. Patient data
 * goes to it, so the account behind ANTHROPIC_API_KEY needs a BAA with Anthropic.
 *
 * A request the model declines for policy reasons is retried by the API on its default substitute
 * model (server-side fallback); one that still ends declined comes back with stopReason 'refusal',
 * and the caller hands the patient to a person.
 */
class PulseModel
{
    /** Opt-in server-side retry on a substitute model when the model declines. */
    private const FALLBACK_BETA = 'server-side-fallback-2026-07-01';

    private ?Client $client = null;

    /** The clinic's Pulse can talk only once a key is set. */
    public function isConfigured(): bool
    {
        return filled(config('services.anthropic.key'));
    }

    /**
     * One turn of a conversation: what Pulse says, or which tools it calls.
     *
     * @param  list<array<string, mixed>>  $system  text blocks, the stable ones first (cached)
     * @param  list<array<string, mixed>>  $tools
     * @param  list<array<string, mixed>>  $messages
     */
    public function respond(array $system, array $tools, array $messages): BetaMessage
    {
        return $this->client()->beta->messages->create(
            maxTokens: 16000,
            messages: $messages,
            model: config('services.anthropic.model'),
            fallbacks: 'default',
            outputConfig: ['effort' => config('services.anthropic.effort')],
            system: $system,
            tools: $tools,
            betas: [self::FALLBACK_BETA],
        );
    }

    /**
     * A decision about (or a rewrite of) one piece of text, as JSON matching `$schema` (structured
     * output); null when the model declined or said nothing.
     *
     * @param  list<array<string, mixed>>  $system
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>|null
     */
    public function decide(array $system, string $text, array $schema, int $maxTokens = 2000, string $effort = 'low'): ?array
    {
        $message = $this->client()->beta->messages->create(
            maxTokens: $maxTokens,
            messages: [['role' => 'user', 'content' => $text]],
            model: config('services.anthropic.model'),
            fallbacks: 'default',
            outputConfig: ['effort' => $effort, 'format' => ['type' => 'json_schema', 'schema' => $schema]],
            system: $system,
            betas: [self::FALLBACK_BETA],
        );
        if ($message->stopReason === 'refusal') {
            return null;
        }
        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                $decided = json_decode($block->text, true);

                return is_array($decided) ? $decided : null;
            }
        }

        return null;
    }

    private function client(): Client
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Pulse has no model key (ANTHROPIC_API_KEY).');
        }

        return $this->client ??= new Client(apiKey: config('services.anthropic.key'));
    }
}
