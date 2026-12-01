<?php

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;

/** A client list to import, and the system it came from (its column matching is remembered by that name). */
class UploadImportRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'source_system' => ['required', 'string', 'max:100'],
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:10240'],
        ];
    }

    public function messages(): array
    {
        return ['file.mimes' => 'Choose a CSV file: in Excel or Google Sheets, "Save as" or "Download" as CSV.'];
    }
}
