<?php

namespace App\Http\Requests\Settings;

use App\Enums\NoteFormat;
use Illuminate\Validation\Rule;

/** Settings → Progress notes. */
class UpdateNotesSettingsRequest extends SettingsPageRequest
{
    public const FIELDS = ['note_format', 'notes_from', 'note_due_days', 'ai_note_drafts'];

    protected function fieldRules(): array
    {
        return [
            'note_format' => ['required', Rule::enum(NoteFormat::class)],
            'notes_from' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'note_due_days' => ['required', 'integer', 'between:1,30'],
            'ai_note_drafts' => ['required', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return ['notes_from.before_or_equal' => 'Pick today or a day before.'];
    }
}
