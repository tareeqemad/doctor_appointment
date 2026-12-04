<?php

namespace App\Http\Requests\Settings;

use App\Enums\Permission;
use App\Models\ConstantDetail;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

class StoreConstantDetailRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can(Permission::SettingsManage->value);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $entered = $this->route('constant')->enteredCode();

        return [
            'name' => ['required', 'string', 'max:150'],
            'code' => $entered === null ? ['prohibited'] : ['required', 'string', 'regex:'.$entered['pattern']],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        $entered = $this->route('constant')->enteredCode();

        return $entered === null ? [] : ['code.regex' => "This isn't a {$entered['label']}, e.g. {$entered['example']}."];
    }

    /**
     * The stored code: typed for a list of standard codes (CPT), otherwise made from the name once.
     * Either way it never changes after that.
     */
    public function code(): string
    {
        if ($this->route('constant')->enteredCode() !== null) {
            return (string) $this->input('code');
        }

        return Str::limit(Str::slug($this->input('name'), '_'), 50, '');
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('code')) {
            $this->merge(['code' => strtoupper(trim((string) $this->input('code')))]);
        }
    }

    /** @return array<int, callable> */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }
                $taken = ConstantDetail::of($this->route('constant')->code)->where('code', $this->code())->exists();

                if ($this->route('constant')->enteredCode() !== null) {
                    if ($taken) {
                        $validator->errors()->add('code', 'This list already has this code.');
                    }
                } elseif ($this->code() === '' || $taken) {
                    $validator->errors()->add('name', 'This list already has a value with this name.');
                }
            },
        ];
    }
}
