<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\EscalationRuleType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Pulse's reading of a patient's text: a crisis or not, by which of the clinic's red-flag rules. */
class TriageTextRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'crisis' => ['required', 'boolean'],
            'rule' => ['nullable', 'required_if_accepted:crisis', 'string', Rule::exists('agent_escalation_rules', 'ulid')->where('organization_id', tenant_id())->where('rule_type', EscalationRuleType::RedFlag->value)->where('is_active', true)->whereNotNull('approved_at')],
            'summary' => ['nullable', 'string', 'max:2000'],
            'llm_model' => ['required', 'string', 'max:100'],
        ];
    }
}
