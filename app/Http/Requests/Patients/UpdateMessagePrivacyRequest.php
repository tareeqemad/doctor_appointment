<?php

namespace App\Http\Requests\Patients;

use App\Enums\MessagePrivacy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** How much a client's messages say, as they asked (empty: the clinic's way). */
class UpdateMessagePrivacyRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['message_privacy' => ['nullable', Rule::enum(MessagePrivacy::class)]];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['message_privacy' => $this->input('message_privacy') ?: null]);
    }
}
