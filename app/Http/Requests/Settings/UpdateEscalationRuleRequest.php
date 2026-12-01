<?php

namespace App\Http\Requests\Settings;

use App\Enums\EscalationAction;
use App\Enums\EscalationRuleType;
use App\Models\AgentEscalationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** New wording for a Pulse safety rule (it then waits for a clinician's approval again). */
class UpdateEscalationRuleRequest extends FormRequest
{
    /** Route middleware can:settings.manage. */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rule = $this->route('rule');
        $isCrisis = $rule instanceof AgentEscalationRule && $rule->rule_type === EscalationRuleType::RedFlag;

        return [
            'description' => ['required', 'string', 'max:500'],
            'examples' => ['required', 'array', 'min:1', 'max:20'],
            'examples.*' => ['required', 'string', 'max:200'],
            'guidance' => ['nullable', 'array', 'max:20'],
            'guidance.*' => ['required', 'string', 'max:300'],
            'script_text' => [$isCrisis ? 'required' : 'nullable', 'string', 'max:1500'],
            // A crisis rule always stops the call and points to 988/911, and can't be switched off.
            'action' => ['required', Rule::enum(EscalationAction::class), $isCrisis ? Rule::in([EscalationAction::StopAnd911->value]) : Rule::notIn([EscalationAction::StopAnd911->value])],
            'is_active' => ['boolean', $isCrisis ? 'accepted' : 'nullable'],
        ];
    }

    public function messages(): array
    {
        return [
            'is_active.accepted' => 'A crisis rule can\'t be switched off.',
            'action.in' => 'A crisis rule always stops and points to 988 or 911.',
            'script_text.required' => 'Write what Pulse says in this moment.',
        ];
    }
}
