<?php

namespace App\Actions\Notes;

use App\Actions\Appointments\ChangeAppointmentStatus;
use App\Actions\Billing\PointDiagnoses;
use App\Enums\AppointmentStatus;
use App\Models\ProgressNote;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Signs a note: every section written, then final (the database refuses any later change). A visit
 * still marked confirmed or checked in is completed with it: the note is the record that it happened.
 * The session keeps the diagnoses it addressed that day (PointDiagnoses), for its superbill or claim.
 */
class SignNote
{
    public function __construct(private ChangeAppointmentStatus $changeStatus, private PointDiagnoses $pointDiagnoses) {}

    public function handle(ProgressNote $note): ProgressNote
    {
        if ($note->isSigned()) {
            return $note;
        }

        $empty = collect($note->format->sections())->filter(fn (array $section, string $key) => trim((string) ($note->content[$key] ?? '')) === '');
        if ($empty->isNotEmpty()) {
            throw ValidationException::withMessages(['content' => 'Write '.$empty->pluck('label')->implode(', ').' before signing.']);
        }

        return DB::transaction(function () use ($note) {
            // final with only its format's sections: text left from another format goes
            $note->update(['content' => array_intersect_key($note->content, $note->format->sections()), 'signed_at' => now(), 'signed_by_user_id' => auth()->id()]);

            $visit = $note->appointment;
            $this->pointDiagnoses->handle($visit);
            if ($visit->status === AppointmentStatus::Confirmed) {
                $this->changeStatus->handle($visit, AppointmentStatus::CheckedIn);
            }
            if ($visit->status === AppointmentStatus::CheckedIn) {
                $this->changeStatus->handle($visit, AppointmentStatus::Completed);
            }

            return $note;
        });
    }
}
