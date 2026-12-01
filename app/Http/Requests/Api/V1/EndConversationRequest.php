<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\ConversationOutcome;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Pulse closes a conversation with how it went. */
class EndConversationRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'outcome' => ['required', Rule::enum(ConversationOutcome::class)],
            'summary' => ['nullable', 'string', 'max:2000'],
            'cost_cents' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
