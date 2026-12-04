<?php

namespace App\Http\Requests\Portal;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/** A client's new password (the one policy). They are signed in already, by password or by a code emailed to them. */
class ChangePortalPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['password' => ['required', 'string', 'confirmed', Password::defaults()]];
    }

    public function messages(): array
    {
        return ['password.confirmed' => 'The two passwords don’t match.'];
    }
}
