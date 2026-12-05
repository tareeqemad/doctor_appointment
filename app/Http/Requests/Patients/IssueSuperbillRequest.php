<?php

namespace App\Http\Requests\Patients;

/** Issue the superbill as previewed: its provider, the sessions on it, and what staff changed per line (a session's code). */
class IssueSuperbillRequest extends PrepareSuperbillRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'provider' => ['required', 'string', 'size:26'],
            'sessions' => ['required', 'array', 'min:1', 'max:62'],
            'sessions.*' => ['string', 'size:26', 'distinct'],
        ];
    }

    public function messages(): array
    {
        return [...parent::messages(), 'sessions.required' => 'Choose at least one session.', 'sessions.max' => 'At most 62 sessions on one superbill.'];
    }
}
