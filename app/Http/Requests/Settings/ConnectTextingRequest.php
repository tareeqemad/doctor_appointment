<?php

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;

/** The clinic's Twilio Account SID and Auth Token (Twilio Console → Account info). */
class ConnectTextingRequest extends FormRequest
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
            'account_sid' => ['required', 'string', 'regex:/^AC[0-9a-f]{32}$/'],
            'auth_token' => ['required', 'string', 'regex:/^[0-9a-f]{32}$/'],
        ];
    }

    public function messages(): array
    {
        return [
            'account_sid.regex' => 'An Account SID starts with AC and has 34 characters.',
            'auth_token.regex' => 'An Auth Token has 32 letters and numbers. Show it in Twilio and copy it again.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['account_sid' => trim((string) $this->input('account_sid')), 'auth_token' => trim((string) $this->input('auth_token'))]);
    }
}
