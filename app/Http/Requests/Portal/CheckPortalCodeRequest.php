<?php

namespace App\Http\Requests\Portal;

use Illuminate\Foundation\Http\FormRequest;

/** The code from the email; the address it went to is kept in the session (SignInCodeController). */
class CheckPortalCodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['code' => ['required', 'digits:6']];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['code' => preg_replace('/\D+/', '', (string) $this->input('code'))]);
    }

    public function messages(): array
    {
        return ['code.digits' => 'The code has 6 digits.'];
    }
}
