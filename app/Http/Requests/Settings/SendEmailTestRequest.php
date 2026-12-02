<?php

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;

/** Where the test email goes: the mailbox itself, or another address the clinic reads. */
class SendEmailTestRequest extends FormRequest
{
    /** Settings admins only (route middleware). */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'to' => ['required', 'string', 'max:254', 'email:rfc,strict'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['to' => mb_strtolower(trim((string) $this->input('to')))]);
    }
}
