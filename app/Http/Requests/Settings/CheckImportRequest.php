<?php

namespace App\Http\Requests\Settings;

use App\Support\Imports\PatientImportFields;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Which column holds what: a name (full, or first and last) and a date of birth at least. */
class CheckImportRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'mapping' => ['array'],
            'mapping.*' => ['nullable', 'string', Rule::in(array_keys(PatientImportFields::FIELDS))],
        ];
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $fields = array_values(array_filter((array) $this->input('mapping')));
            $hasName = in_array('full_name', $fields, true) || (in_array('first_name', $fields, true) && in_array('last_name', $fields, true));
            match (true) {
                ! $hasName => $validator->errors()->add('mapping', 'Choose the column with the name (or the first and last names).'),
                ! in_array('date_of_birth', $fields, true) => $validator->errors()->add('mapping', 'Choose the column with the date of birth.'),
                count($fields) !== count(array_unique($fields)) => $validator->errors()->add('mapping', 'Each field can come from one column only.'),
                default => null,
            };
        }];
    }
}
