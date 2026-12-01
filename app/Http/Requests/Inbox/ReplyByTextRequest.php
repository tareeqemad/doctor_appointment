<?php

namespace App\Http\Requests\Inbox;

use Illuminate\Foundation\Http\FormRequest;

/** A person's text to the patient on a task (ReplyByText). */
class ReplyByTextRequest extends FormRequest
{
    /** Two SMS segments, signed with the clinic's name. */
    public const MAX_LENGTH = 280;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['body' => ['required', 'string', 'max:'.self::MAX_LENGTH]];
    }

    public function messages(): array
    {
        return ['body.required' => 'Write the text first.'];
    }
}
