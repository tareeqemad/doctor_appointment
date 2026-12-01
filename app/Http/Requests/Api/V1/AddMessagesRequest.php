<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\Speaker;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** What was said, one turn or a batch of turns per request (in order). */
class AddMessagesRequest extends FormRequest
{
    /** Turns per request: a call's worth fits, a runaway loop doesn't. */
    public const MAX_TURNS = 100;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'messages' => ['required', 'array', 'min:1', 'max:'.self::MAX_TURNS],
            'messages.*.speaker' => ['required', Rule::in([Speaker::Patient->value, Speaker::Agent->value])],
            'messages.*.content' => ['required', 'string', 'max:5000'],
        ];
    }
}
