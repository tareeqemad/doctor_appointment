<?php

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;

/** The key the clinic made in its Stripe account for Vistora (Developers → API keys). */
class ConnectPaymentsRequest extends FormRequest
{
    /** Settings admins only (route middleware). */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['secret_key' => ['required', 'string', 'max:255', 'regex:/^(rk|sk)_(live|test)_[A-Za-z0-9]{16,}$/']];
    }

    public function messages(): array
    {
        return ['secret_key.regex' => 'A Stripe key starts with rk_live_ (restricted, best) or sk_live_. Copy it again from Stripe.'];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['secret_key' => trim((string) $this->input('secret_key'))]);
    }
}
