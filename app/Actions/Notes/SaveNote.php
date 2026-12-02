<?php

namespace App\Actions\Notes;

use App\Enums\NoteFormat;
use App\Models\Appointment;
use App\Models\ProgressNote;
use Illuminate\Validation\ValidationException;

/** Keeps a visit's note as a draft (created on the first save). A signed note is final: refused here. */
class SaveNote
{
    /**
     * @param  array<string, ?string>  $content  section => text, for the format's sections
     * @param  bool  $aiDrafted  it started from a model's draft: once true, it stays true
     */
    public function handle(Appointment $visit, NoteFormat $format, array $content, bool $aiDrafted = false): ProgressNote
    {
        $note = $visit->note()->first();
        if ($note?->isSigned()) {
            throw ValidationException::withMessages(['content' => 'This note is signed. Add an addendum instead.']);
        }

        $sections = array_keys($format->sections());
        $kept = array_map(fn (string $key) => trim((string) ($content[$key] ?? '')), array_combine($sections, $sections));

        return $note
            ? tap($note)->update(['format' => $format, 'content' => $kept, 'ai_drafted' => $note->ai_drafted || $aiDrafted])
            : $visit->note()->create([
                'ai_drafted' => $aiDrafted,
                'organization_id' => $visit->organization_id,
                'patient_id' => $visit->patient_id,
                'provider_id' => $visit->provider_id,
                'format' => $format,
                'content' => $kept,
            ]);
    }
}
