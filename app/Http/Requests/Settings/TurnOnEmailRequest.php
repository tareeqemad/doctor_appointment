<?php

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Email goes on: the code from the test email (it went from the mailbox and arrived), and the clinic's
 * word on its BAA with the provider; a free account has none, and the clinic was told so instead.
 */
class TurnOnEmailRequest extends FormRequest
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
            'code' => ['required', 'digits:6'],
            'has_baa' => ['boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'code.required' => 'Type the code from the test email.',
            'code.digits' => 'The code has 6 digits.',
        ];
    }
}
