<?php

namespace App\Http\Requests\Settings;

use App\Models\ConstantDetail;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

class StoreConstantDetailRequest extends FormRequest
{
    // TODO: check the settings.manage permission once roles are enforced.
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
        ];
    }

    /** The stored code is made from the name once, and never changes after that. */
    public function code(): string
    {
        return Str::limit(Str::slug($this->input('name'), '_'), 50, '');
    }

    /** @return array<int, callable> */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                $taken = ConstantDetail::of($this->route('constant')->code)->where('code', $this->code())->exists();

                if ($this->code() === '' || $taken) {
                    $validator->errors()->add('name', 'This list already has a value with this name.');
                }
            },
        ];
    }
}
