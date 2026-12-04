<?php

namespace App\Http\Requests\Patients;

use Illuminate\Foundation\Http\FormRequest;

/** Whether a client gets a superbill each month (Settings → Billing says on which day). Who may is the route's (billing.charge). */
class MonthlySuperbillRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'monthly' => ['required', 'boolean'],
        ];
    }
}
