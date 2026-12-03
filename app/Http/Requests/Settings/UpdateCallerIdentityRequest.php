<?php

namespace App\Http\Requests\Settings;

use App\Enums\IdentityCheck;
use App\Models\OrganizationSettings;
use Illuminate\Validation\Rule;

/** Settings → Caller identity. Asking less than before must be confirmed: it lowers protection against impersonation. */
class UpdateCallerIdentityRequest extends SettingsPageRequest
{
    public const FIELDS = ['identity_check', 'show_caller_name'];

    protected function fieldRules(): array
    {
        $current = OrganizationSettings::current()->identity_check;
        $isWeaker = fn () => IdentityCheck::tryFrom((string) $this->input('identity_check'))?->strength() < $current->strength();

        return [
            'identity_check' => ['required', Rule::enum(IdentityCheck::class)],
            'show_caller_name' => ['required', 'boolean'],
            // the page always sends it; only a weaker choice needs it ticked
            'confirm_weaker' => $isWeaker() ? ['accepted'] : ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return ['confirm_weaker.accepted' => 'Confirm that Pulse should ask callers less than before.'];
    }
}
