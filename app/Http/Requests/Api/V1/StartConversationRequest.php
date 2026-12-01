<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\Channel;
use App\Enums\Direction;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Pulse opens a conversation when a call or chat starts. */
class StartConversationRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'channel' => ['required', Rule::in([Channel::Voice->value, Channel::Sms->value, Channel::Web->value])],
            'direction' => ['nullable', Rule::enum(Direction::class)],
            'caller_phone' => ['nullable', 'string', 'regex:/^\+?1?[\s.-]*\(?\d{3}\)?[\s.-]*\d{3}[\s.-]*\d{4}$/'],
            'clinic_number' => ['nullable', 'string', 'max:20'],
            'external_call_id' => ['nullable', 'string', 'max:100'],
            'llm_model' => ['required', 'string', 'max:100'],
            // what the phone company said about the caller's number (STIR/SHAKEN): A = confirmed
            'caller_attestation' => ['nullable', Rule::in(['A', 'B', 'C'])],
        ];
    }
}
