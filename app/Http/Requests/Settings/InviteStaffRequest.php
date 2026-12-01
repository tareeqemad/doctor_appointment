<?php

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Someone to add to the team, and their role (a built-in one or the clinic's own). */
class InviteStaffRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'role' => ['required', 'string', Rule::exists('roles', 'slug')->where(fn ($q) => $q->whereNull('organization_id')->orWhere('organization_id', tenant_id()))],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['name' => Str::squish((string) $this->input('name')), 'email' => Str::lower(trim((string) $this->input('email')))]);
    }
}
