<?php

namespace App\Http\Requests\Notes;

use App\Actions\Billing\PointDiagnoses;
use Illuminate\Foundation\Http\FormRequest;

/** The diagnoses a session addressed, in order: up to four of the client's own, the first is A. */
class OrderVisitDiagnosesRequest extends FormRequest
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
            'diagnoses' => ['present', 'array', 'max:'.PointDiagnoses::MAX],
            'diagnoses.*' => ['integer', 'distinct'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'diagnoses.max' => 'At most '.PointDiagnoses::MAX.' diagnoses.',
            'diagnoses.*.distinct' => 'Each diagnosis once.',
        ];
    }

    /** @return list<int> in order, A first */
    public function diagnosisIds(): array
    {
        return array_map('intval', array_values($this->validated('diagnoses')));
    }
}
