<?php

namespace App\Actions\Notes;

use App\Models\ProgressNote;
use App\Models\ProgressNoteAddendum;
use Illuminate\Validation\ValidationException;

/** Something to add to a signed note: kept apart, dated and attributed, the note itself unchanged. */
class AddAddendum
{
    public function handle(ProgressNote $note, string $body): ProgressNoteAddendum
    {
        if (! $note->isSigned()) {
            throw ValidationException::withMessages(['body' => 'The note is still a draft: change it directly.']);
        }

        return $note->addenda()->create(['organization_id' => $note->organization_id, 'body' => trim($body)]);
    }
}
