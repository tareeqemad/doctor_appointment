<?php

namespace App\Http\Requests\Patients;

use Illuminate\Foundation\Http\FormRequest;

/** What a clinician typed to find a diagnosis code; nothing yet asks for the codes they give most. */
class SearchDiagnosisCodesRequest extends FormRequest
{
    /** Who may search is the route's (notes.write). */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['search' => ['nullable', 'string', 'min:2', 'max:100']];
    }
}
