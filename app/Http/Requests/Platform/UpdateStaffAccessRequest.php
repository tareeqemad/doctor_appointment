<?php

namespace App\Http\Requests\Platform;

use Illuminate\Foundation\Http\FormRequest;

/** Platform support turning a clinic member's access off, or back on. */
class UpdateStaffAccessRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;   // the 'platform' middleware lets only platform staff in
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return ['is_active' => ['required', 'boolean']];
    }
}
