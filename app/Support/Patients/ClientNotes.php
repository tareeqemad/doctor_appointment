<?php

namespace App\Support\Patients;

use App\Actions\Audit\RecordAuditEvent;
use App\Actions\Notes\NoteAuthor;
use App\Enums\AuditAction;
use App\Models\Appointment;
use App\Models\OrganizationSettings;
use App\Models\Patient;
use App\Models\PatientGroup;
use App\Models\ProgressNote;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The progress notes one reader may see in one place, the only way a screen gets them:
 *
 *  - a client's chart, or beside one of their own sessions: their individual sessions' notes only;
 *  - a couple's or family's page, or beside a session together: that group's sessions' notes only.
 *
 * So a partner never reads the other's individual sessions, wherever notes are shown. Which notes the
 * reader may read is NoteAuthor::canRead; every note whose words are shown goes in the audit trail
 * (open). A list of dates and formats is not the notes' words, so it isn't logged.
 */
final class ClientNotes
{
    private function __construct(private User $reader, private Patient|PatientGroup $about) {}

    /** The notes on a client's chart (their sessions alone) or on a couple's or family's page. */
    public static function of(User $reader, Patient|PatientGroup $about): self
    {
        return new self($reader, $about);
    }

    /** The notes beside a session's own: that group's for a session together, else the client's own. */
    public static function beside(User $reader, Appointment $visit): self
    {
        return new self($reader, $visit->patient_group_id ? $visit->patientGroup : $visit->patient);
    }

    /** Signed notes here, the latest session first; each carries its session's `visit_at` and `visit_ulid`. */
    public function signed(): Builder
    {
        return ProgressNote::query()
            ->whereNotNull('progress_notes.signed_at')
            ->join('appointments', 'appointments.id', '=', 'progress_notes.appointment_id')
            ->when(
                $this->about instanceof PatientGroup,
                fn (Builder $query) => $query->where('appointments.patient_group_id', $this->about->id),
                fn (Builder $query) => $query->where('progress_notes.patient_id', $this->about->id)->whereNull('appointments.patient_group_id'),
            )
            ->orderByDesc('appointments.starts_at')
            ->orderByDesc('progress_notes.id')
            ->select('progress_notes.*', 'appointments.starts_at as visit_at', 'appointments.ulid as visit_ulid');
    }

    /** The latest signed note here this reader may read, its viewing in the audit trail; null when there is none. */
    public function latest(): ?ProgressNote
    {
        $latest = $this->signed()->with('provider', 'addenda')->lazy(20)->first(fn (ProgressNote $note) => NoteAuthor::canRead($this->reader, $note));

        return $latest ? $this->open(collect([$latest]))->first() : null;
    }

    /** Held sessions here still owing a signed note (Appointment::needsNote), the oldest first. */
    public function due(): Builder
    {
        return Appointment::query()
            ->needsNote(OrganizationSettings::current()->notes_from)
            ->when(
                $this->about instanceof PatientGroup,
                fn (Builder $query) => $query->where('patient_group_id', $this->about->id),
                fn (Builder $query) => $query->where('patient_id', $this->about->id)->whereNull('patient_group_id'),
            )
            ->orderBy('starts_at')
            ->orderBy('id');
    }

    /**
     * The notes this reader may read, of those fetched.
     *
     * @param  Collection<int, ProgressNote>  $notes
     * @return Collection<int, ProgressNote>
     */
    public function readable(Collection $notes): Collection
    {
        return $notes->filter(fn (ProgressNote $note) => NoteAuthor::canRead($this->reader, $note))->values();
    }

    /**
     * The notes whose words are about to be shown: only those the reader may read, each one's viewing
     * kept in the audit trail.
     *
     * @param  Collection<int, ProgressNote>  $notes
     * @return Collection<int, ProgressNote>
     */
    public function open(Collection $notes): Collection
    {
        $readable = $this->readable($notes);
        $readable->each(fn (ProgressNote $note) => app(RecordAuditEvent::class)->handle(AuditAction::View, $note));

        return $readable;
    }
}
