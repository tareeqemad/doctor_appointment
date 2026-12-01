<?php

namespace App\Services\Pulse\Tools;

use App\Models\AgentConversation;
use App\Services\Pulse\Schema\Param;
use App\Services\Pulse\ToolDenied;

/**
 * One thing Pulse can ask Vistora to do (AgentTool names them). A tool declares its arguments once
 * (Param), says whether it changes data (then a retry must carry an Idempotency-Key), and does its
 * work on arguments that are already validated. Every rule lives here, never in Pulse's prompt.
 * Results carry what Pulse needs to speak, never more (minimum necessary).
 */
abstract class Tool
{
    /** What the tool is for, written for Pulse's model. */
    abstract public function description(): string;

    /** @return list<Param> */
    public function parameters(): array
    {
        return [];
    }

    /** Tools that change something need an Idempotency-Key, so a retried request never acts twice. */
    public function changesData(): bool
    {
        return false;
    }

    /**
     * @param  array<string, mixed>  $input  validated against parameters()
     * @return array<string, mixed>
     *
     * @throws ToolDenied when a rule says no (Pulse tells the caller in its own words)
     */
    abstract public function handle(AgentConversation $conversation, array $input): array;

    /** @return array<string, list<mixed>> */
    final public function rules(): array
    {
        return collect($this->parameters())->flatMap(fn (Param $param) => $param->rules())->all();
    }

    /** @return array<string, mixed> JSON Schema of the arguments */
    final public function inputSchema(): array
    {
        $parameters = collect($this->parameters());

        return [
            'type' => 'object',
            'properties' => $parameters->mapWithKeys(fn (Param $param) => [$param->name => $param->jsonSchema()])->all() ?: new \stdClass,
            'required' => $parameters->filter->isRequired()->map->name->values()->all(),
            'additionalProperties' => false,
        ];
    }
}
