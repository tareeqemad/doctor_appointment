<?php

namespace App\Http\Requests\Notes;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** What a session is billed as (a CPT code from the clinic's list) and its fee, in dollars as typed. */
class UpdateVisitBillingRequest extends FormRequest
{
    /** Who may is the controller's (NoteAuthor::canWrite: whoever writes the session's note). */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'procedure_code' => ['nullable', Rule::in(constant_codes('procedure_codes'))],
            'fee' => ['nullable', 'numeric', 'min:0', 'max:99999', 'decimal:0,2'],
        ];
    }

    public function messages(): array
    {
        return ['fee.decimal' => 'Dollars and cents, e.g. 150 or 150.00.'];
    }

    /** @return array{procedure_code: ?string, fee_cents: ?int} appointments columns */
    public function billing(): array
    {
        return [
            'procedure_code' => $this->validated('procedure_code'),
            'fee_cents' => $this->filled('fee') ? to_cents($this->input('fee')) : null,
        ];
    }
}
