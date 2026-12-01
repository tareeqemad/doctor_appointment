<?php

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A member's role, and whether they can still sign in to this clinic. */
class UpdateStaffRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'role' => ['required', 'string', Rule::exists('roles', 'slug')->where(fn ($q) => $q->whereNull('organization_id')->orWhere('organization_id', tenant_id()))],
            'is_active' => ['required', 'boolean'],
        ];
    }
}
