<?php

namespace App\Http\Requests\Patients;

use App\Models\Appointment;
use Illuminate\Foundation\Http\FormRequest;

/** How much to charge a client's saved card, in dollars, and the session it's for (optional, theirs). */
class ChargeClientRequest extends FormRequest
{
    /** Who may charge is the route's (billing.charge). */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'min:1', 'max:5000', 'decimal:0,2'],
            'session' => ['nullable', 'string', 'size:26'],
        ];
    }

    public function messages(): array
    {
        return ['amount.min' => 'At least $1.', 'amount.max' => 'At most $5,000 at a time.', 'amount.decimal' => 'Dollars and cents, e.g. 150 or 150.00.'];
    }

    public function amountCents(): int
    {
        return (int) round((float) $this->input('amount') * 100);
    }

    /** The session it pays for: one this client is in, or none. */
    public function session(): ?Appointment
    {
        return $this->filled('session')
            ? $this->route('patient')->sessions()->where('appointments.ulid', $this->input('session'))->firstOrFail()
            : null;
    }
}
