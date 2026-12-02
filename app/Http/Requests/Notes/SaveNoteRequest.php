<?php

namespace App\Http\Requests\Notes;

use App\Enums\NoteFormat;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A note's format and the text of its sections (saved as a draft, or signed). */
class SaveNoteRequest extends FormRequest
{
    /** Longest text one section takes (a long session written out in full). */
    public const SECTION_MAX = 20000;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'format' => ['required', Rule::enum(NoteFormat::class)],
            'content' => ['present', 'array'],
            'content.*' => ['nullable', 'string', 'max:'.self::SECTION_MAX],
            'ai_drafted' => ['boolean'],   // it started from a model's draft (DraftNote)
        ];
    }

    public function noteFormat(): NoteFormat
    {
        return NoteFormat::from($this->validated('format'));
    }

    /** @return array<string, ?string> */
    public function content(): array
    {
        return $this->validated('content') ?? [];
    }
}
