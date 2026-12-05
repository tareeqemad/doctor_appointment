<?php

namespace App\Http\Requests\Appointments;

use Illuminate\Foundation\Http\FormRequest;

/** A video session's own link (a meeting made for it), or none: its provider's room (route middleware as for a visit's status). */
class ChangeVideoLinkRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'video_url' => ['nullable', 'url:https', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'video_url.url' => 'Use the full https:// link to the meeting.',
        ];
    }
}
