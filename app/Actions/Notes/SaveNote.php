<?php

namespace App\Actions\Notes;

use App\Enums\NoteFormat;
use App\Models\Appointment;
use App\Models\ProgressNote;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Keeps a visit's note as a draft (created on the first save), the row locked so a save and a sign
 * never cross. A draft keeps the text of any format's sections (switching SOAP → DAP and back loses
 * nothing); signing keeps only the signed format's. A signed note is final: refused here.
 */
class SaveNote
{
    /**
     * @param  array<string, ?string>  $content  section => text, for the format's sections
     * @param  bool  $aiDrafted  it started from a model's draft: once true, it stays true
     */
    public function handle(Appointment $visit, NoteFormat $format, array $content, bool $aiDrafted = false): ProgressNote
    {
        return DB::transaction(function () use ($visit, $format, $content, $aiDrafted) {
            $note = $visit->note()->lockForUpdate()->first();
            if ($note?->isSigned()) {
                throw ValidationException::withMessages(['content' => 'This note is signed. Add an addendum instead.']);
            }

            $known = NoteFormat::allSectionKeys();
            $kept = collect($content)->only($known)->map(fn (?string $text) => trim((string) $text))->filter(fn (string $text) => $text !== '')->all();

            return $note
                ? tap($note)->update(['format' => $format, 'content' => $kept, 'ai_drafted' => $note->ai_drafted || $aiDrafted])
                : $visit->note()->create([
                    'organization_id' => $visit->organization_id,
                    'patient_id' => $visit->patient_id,
                    'provider_id' => $visit->provider_id,
                    'format' => $format,
                    'content' => $kept,
                    'ai_drafted' => $aiDrafted,
                ]);
        });
    }
}
