<?php

namespace App\Http\Requests\Notes;

use App\Actions\Notes\DraftNote;
use App\Enums\NoteFormat;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The provider's own notes from a session, for a draft in a format. */
class DraftNoteRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'format' => ['required', Rule::enum(NoteFormat::class)],
            'summary' => ['required', 'string', 'min:20', 'max:'.DraftNote::SUMMARY_MAX],
        ];
    }

    public function messages(): array
    {
        return ['summary.min' => clinic_words('Write a few lines about the :visit first.')];
    }

    public function noteFormat(): NoteFormat
    {
        return NoteFormat::from($this->validated('format'));
    }
}
