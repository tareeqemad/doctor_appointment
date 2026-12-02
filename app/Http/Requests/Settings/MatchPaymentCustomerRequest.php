<?php

namespace App\Http\Requests\Settings;

use App\Models\Patient;
use Illuminate\Foundation\Http\FormRequest;

/** A Stripe customer is this client (`patient`), or no client of the clinic's (`ignore`). */
class MatchPaymentCustomerRequest extends FormRequest
{
    /** Settings admins only (route middleware). */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'patient' => ['nullable', 'required_without:ignore', 'string', 'size:26'],
            'ignore' => ['nullable', 'boolean'],
        ];
    }

    /** The client picked, or null to set the customer aside. */
    public function client(): ?Patient
    {
        return $this->boolean('ignore') ? null : Patient::where('ulid', $this->input('patient'))->firstOrFail();
    }
}
