<?php

namespace App\Http\Requests\Settings;

use App\Support\BlindIndex;
use Illuminate\Foundation\Http\FormRequest;

/** A staff mobile the test text goes to. */
class SendTextingTestRequest extends FormRequest
{
    /** Settings admins only (route middleware). */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['phone' => ['required', 'string', 'regex:/^\+1\d{10}$/']];
    }

    public function messages(): array
    {
        return ['phone.regex' => 'Enter a 10-digit US mobile number.', 'phone.required' => 'Enter the mobile the test goes to.'];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['phone' => BlindIndex::normalizePhone((string) $this->input('phone'))]);
    }
}
