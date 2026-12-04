<?php

namespace App\Http\Requests\Portal;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/** Setting up a portal account from an invitation: a password of their own (the one policy) and the terms agreed. */
class AcceptPortalInviteRequest extends FormRequest
{
    /** Anyone holding the link (route middleware patient-link:portal_invite checked it). */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // a client who already has an account signs in to it instead (InvitationController)
            'password' => [$this->user('portal') ? 'nullable' : 'required', 'string', 'confirmed', Password::defaults()],
            'agreed' => ['accepted'],
        ];
    }

    public function messages(): array
    {
        return [
            'agreed.accepted' => 'Tick the box to agree before you continue.',
            'password.confirmed' => 'The two passwords don’t match.',
        ];
    }
}
