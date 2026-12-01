<?php

namespace App\Http\Requests\Settings;

use App\Enums\MoveDirection;
use App\Enums\Permission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MoveConstantDetailRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can(Permission::SettingsManage->value);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'direction' => ['required', Rule::enum(MoveDirection::class)],
        ];
    }

    public function direction(): MoveDirection
    {
        return $this->enum('direction', MoveDirection::class);
    }
}
