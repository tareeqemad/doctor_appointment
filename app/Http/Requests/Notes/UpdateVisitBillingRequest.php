<?php

namespace App\Http\Requests\Notes;

use App\Models\Constant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * What a session is billed as: its codes in order (the main one first, then add-ons such as 90785), each
 * from the clinic's list, with its units and fee in dollars as typed.
 */
class UpdateVisitBillingRequest extends FormRequest
{
    /** Codes on one session: a main one and a few add-ons. */
    public const MAX_PROCEDURES = 4;

    /** Who may is the controller's (NoteAuthor::canWrite: whoever writes the session's note). */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'procedures' => ['present', 'array', 'max:'.self::MAX_PROCEDURES],
            // an add-on is billed beside a main code, never first
            'procedures.0.procedure_code' => [Rule::notIn(Constant::ADD_ON_PROCEDURE_CODES)],
            'procedures.*.procedure_code' => ['required', 'distinct', Rule::in(constant_codes('procedure_codes'))],
            'procedures.*.units' => ['required', 'integer', 'min:1', 'max:99'],
            'procedures.*.fee' => ['nullable', 'numeric', 'min:0', 'max:99999', 'decimal:0,2'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'procedures.max' => 'At most '.self::MAX_PROCEDURES.' codes.',
            'procedures.*.procedure_code.distinct' => 'Each code once.',
            'procedures.0.procedure_code.not_in' => 'An add-on code needs a main code before it.',
            'procedures.*.procedure_code.in' => 'Choose a code from your list.',
            'procedures.*.fee.decimal' => 'Dollars and cents, e.g. 150 or 150.00.',
        ];
    }

    /** @return list<array{procedure_code: string, units: int, fee_cents: ?int}> in order, the main code first */
    public function procedures(): array
    {
        return array_map(fn (array $procedure) => [
            'procedure_code' => $procedure['procedure_code'],
            'units' => (int) $procedure['units'],
            'fee_cents' => filled($procedure['fee'] ?? null) ? to_cents($procedure['fee']) : null,
        ], array_values($this->validated('procedures') ?? []));
    }
}
