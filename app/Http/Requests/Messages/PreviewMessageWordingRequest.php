<?php

namespace App\Http\Requests\Messages;

use App\Enums\MessageKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Words being written, to show as clients would get them: anything goes, the preview says what's wrong. */
class PreviewMessageWordingRequest extends FormRequest
{
    /** Who may is the route's (Settings or the platform console). */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::enum(MessageKind::class)],
            'subject' => ['nullable', 'string', 'max:200'],
            'body' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
