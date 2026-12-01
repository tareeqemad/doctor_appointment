<?php

namespace App\Http\Resources\Agent;

use App\Models\AgentEscalationRule;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One of the clinic's approved safety rules, as Pulse reads it on a call (ClinicInfo) and in a text
 * (AgentTextController): when it applies, examples, what to do.
 *
 * @mixin AgentEscalationRule
 */
class SafetyRuleResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'rule' => $this->ulid,
            'name' => $this->name,
            'kind' => $this->rule_type->value,
            'action' => $this->action->value,
            'when' => $this->match_definition['description'] ?? '',
            'examples' => $this->match_definition['examples'] ?? [],
            'guidance' => $this->match_definition['guidance'] ?? [],
            'script' => $this->script_text,
        ];
    }
}
