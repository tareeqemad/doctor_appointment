<?php

namespace App\Http\Controllers\Notes;

use App\Actions\Audit\RecordAuditEvent;
use App\Actions\Notes\AddAddendum;
use App\Actions\Notes\DraftNote;
use App\Actions\Notes\NoteAuthor;
use App\Actions\Notes\SaveNote;
use App\Actions\Notes\SignNote;
use App\Enums\AppointmentStatus;
use App\Enums\Attendance;
use App\Enums\AuditAction;
use App\Enums\NoteFormat;
use App\Http\Controllers\Controller;
use App\Http\Requests\Notes\AddAddendumRequest;
use App\Http\Requests\Notes\DraftNoteRequest;
use App\Http\Requests\Notes\SaveNoteRequest;
use App\Models\Appointment;
use App\Models\OrganizationSettings;
use App\Models\PatientDiagnosis;
use App\Models\ProgressNote;
use App\Models\ProgressNoteAddendum;
use App\Models\Provider;
use App\Services\Pulse\PulseModel;
use App\Support\Patients\ClientNotes;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Notes: the visits still needing a signed note (oldest first), and a visit's note: written in a format,
 * saved as a draft as it's typed, signed once (then final; addenda after).
 */
class NoteController extends Controller
{
    public function __construct(private PulseModel $model) {}

    /** Session key: a draft was written for this visit's note (the note is then marked ai_drafted, whatever the page sends). */
    private const DRAFTED = 'notes.drafted.';

    /** Earlier signed notes of the client shown beside the one being written. */
    private const EARLIER_NOTES = 5;

    public function index(Request $request): Response
    {
        $providers = Provider::where('is_active', true)->orderBy('last_name')->get();
        // a provider sees their own by default; anyone may look at everyone's or another's
        $provider = $request->query('provider') === 'all'
            ? null
            : ($providers->firstWhere('ulid', (string) $request->query('provider')) ?? $providers->firstWhere('user_id', $request->user()->id));

        $settings = OrganizationSettings::current();
        $due = Appointment::query()
            ->needsNote($settings->notes_from)
            ->when($provider, fn (Builder $q) => $q->where('provider_id', $provider->id))
            ->with('patient', 'patientGroup.members', 'appointmentType', 'provider', 'location', 'note:id,appointment_id,updated_at')
            ->orderBy('starts_at')
            ->orderBy('id');

        return Inertia::render('notes/Index', [
            'provider' => $provider?->ulid ?? 'all',
            'providers' => Provider::options(),
            'total' => fn () => (clone $due)->count(),
            'visits' => Inertia::scroll(fn () => $due->simplePaginate(config('ui.index.per_page'))->through(fn (Appointment $visit) => [
                'ulid' => $visit->ulid,
                'client' => $visit->shownAs()['name'],
                'initials' => $visit->shownAs()['initials'],
                'together' => $visit->patientGroup?->kind->label(),
                'mrn' => $visit->patient->mrn,
                'when' => $visit->localStart()->format('D, M j · g:i A'),
                ...$this->dueBy($visit, $settings),
                'what' => $visit->appointmentType->name,
                'with' => $visit->provider->display_name,
                'draft' => $visit->note ? 'Draft saved '.$visit->note->updated_at->diffForHumans() : null,
            ]))->matchOn('data.ulid'),
        ]);
    }

    public function edit(Request $request, Appointment $appointment, RecordAuditEvent $recordAuditEvent): Response
    {
        $appointment->load('patient', 'patientGroup.members', 'appointmentType', 'provider', 'location', 'note.addenda.createdBy', 'note.signedBy');
        $note = $appointment->note;
        $recordAuditEvent->handle(AuditAction::View, $note ?? $appointment);

        // that group's earlier notes beside a session together, the client's own beside theirs (ClientNotes)
        $notes = ClientNotes::beside($request->user(), $appointment);
        $earlier = $notes->open($notes->signed()
            ->where('progress_notes.id', '<>', $note?->id ?? 0)
            ->where('appointments.starts_at', '<', $appointment->starts_at)
            ->with('provider')
            ->limit(self::EARLIER_NOTES)
            ->get());

        // a new note starts in the format this provider last used for this client, else the clinic's
        $format = $note?->format
            ?? $earlier->firstWhere('provider_id', $appointment->provider_id)?->format
            ?? OrganizationSettings::current()->note_format;

        return Inertia::render('notes/Edit', [
            'visit' => [
                'ulid' => $appointment->ulid,
                'when' => $appointment->localStart()->format('l, F j, Y · g:i A'),
                'what' => $appointment->appointmentType->name,
                'with' => $appointment->provider->display_name,
                'status' => badge($appointment->status),
                // the how-many-th session of this kind: individual, or with this couple or family
                'session' => ($appointment->patientGroup
                    ? $appointment->patientGroup->appointments()->where('status', AppointmentStatus::Completed)
                    : $appointment->patient->sessions()->whereNull('appointments.patient_group_id')->where('appointment_attendees.attendance', Attendance::Attended)
                )->where('appointments.starts_at', '<', $appointment->starts_at)->count() + 1,
                'together' => $appointment->patientGroup?->kind->label(),
                'group' => $appointment->patientGroup?->ulid,   // a session together: its page, not one person's chart
            ],
            'client' => ['ulid' => $appointment->patient->ulid, 'name' => $appointment->shownAs()['name'], 'mrn' => $appointment->patient->mrn],
            // what the session is billed as: its type's code and fee at booking, until its provider says otherwise
            'billing' => [
                'procedure_code' => $appointment->procedure_code,
                'procedure_label' => $appointment->procedure_code === null ? null : constant_name('procedure_codes', $appointment->procedure_code),
                'fee' => $appointment->fee_cents === null ? null : number_format($appointment->fee_cents / 100, 2, '.', ''),
                'fee_label' => $appointment->fee_cents === null ? null : money($appointment->fee_cents),
                // what it is billed for: the client's diagnoses in effect on the day of the session, the primary first
                'diagnoses' => $appointment->patient->diagnoses()->inEffectOn($appointment->localStart()->toDateString())->with('diagnosisCode')->orderByDesc('is_primary')->orderBy('diagnosed_on')->get()
                    ->map(fn (PatientDiagnosis $diagnosis) => ['code' => $diagnosis->diagnosisCode->code, 'description' => $diagnosis->diagnosisCode->description, 'is_primary' => $diagnosis->is_primary])->all(),
            ],
            'procedureCodes' => fn () => constants('procedure_codes'),
            'note' => [
                'format' => $format->value,
                'content' => $note?->content ?? (object) [],
                'saved' => $note?->updated_at?->diffForHumans(),
                'ai_drafted' => (bool) $note?->ai_drafted,
                'signed' => $note?->isSigned() ? ['at' => $appointment->inLocalTime($note->signed_at)->format('M j, Y g:i A'), 'by' => $note->signedBy?->name] : null,
                'addenda' => $note?->addenda->map(fn (ProgressNoteAddendum $addendum) => [
                    'body' => $addendum->body,
                    'by' => $addendum->createdBy?->name,
                    'at' => $appointment->inLocalTime($addendum->created_at)->format('M j, Y g:i A'),
                ]) ?? [],
            ],
            'earlier' => $earlier->map(fn (ProgressNote $shown) => [
                'when' => $appointment->inLocalTime(CarbonImmutable::parse($shown->visit_at))->format('M j, Y'),
                'by' => $shown->provider_id === $appointment->provider_id ? null : $shown->provider->display_name,   // the same provider goes without saying
                'format' => $shown->format->value,
                'content' => $shown->content,
            ]),
            'formats' => NoteFormat::forEditor(),
            'canWrite' => $canWrite = NoteAuthor::canWrite($request->user(), $appointment),
            'isHeld' => NoteAuthor::isHeld($appointment),
            // a draft from the provider's own summary: when the clinic turned it on and a model key is set
            'aiDrafts' => $canWrite && ! $note?->isSigned() && OrganizationSettings::current()->ai_note_drafts && $this->model->isConfigured(),
            'summaryMax' => DraftNote::SUMMARY_MAX,
            'sectionMax' => SaveNoteRequest::SECTION_MAX,
        ]);
    }

    /** Saves the draft (the editor saves as it's typed). */
    public function update(SaveNoteRequest $request, Appointment $appointment, SaveNote $saveNote): RedirectResponse
    {
        abort_unless(NoteAuthor::canWrite($request->user(), $appointment), 403, clinic_words('Only the :visit\'s provider writes its note.'));
        $saveNote->handle($appointment, $request->noteFormat(), $request->content(), $this->wasDrafted($request, $appointment));

        return back();
    }

    /** Saves what's on screen and signs it; then the next note this provider owes opens. */
    public function sign(SaveNoteRequest $request, Appointment $appointment, SaveNote $saveNote, SignNote $signNote): RedirectResponse
    {
        abort_unless(NoteAuthor::canWrite($request->user(), $appointment), 403, clinic_words('Only the :visit\'s provider signs its note.'));

        DB::transaction(fn () => $signNote->handle($saveNote->handle($appointment, $request->noteFormat(), $request->content(), $this->wasDrafted($request, $appointment))));

        $owed = Appointment::query()->needsNote(OrganizationSettings::current()->notes_from)->where('provider_id', $appointment->provider_id);
        $next = (clone $owed)->orderBy('starts_at')->first();
        $left = $next ? (clone $owed)->count() : 0;

        return $next
            ? to_route('notes.edit', $next->ulid)->with('success', "{$appointment->patient->full_name}'s note is signed. {$left} left; next: {$next->patient->full_name}.")
            : to_route('notes.index')->with('success', "{$appointment->patient->full_name}'s note is signed. All caught up.");
    }

    /** A draft of the note from the provider's own summary (only that summary goes, without the client's name). */
    public function draft(DraftNoteRequest $request, Appointment $appointment, DraftNote $draftNote, RecordAuditEvent $recordAuditEvent): JsonResponse
    {
        abort_unless(NoteAuthor::canWrite($request->user(), $appointment) && OrganizationSettings::current()->ai_note_drafts && $this->model->isConfigured(), 403);
        abort_if($appointment->note?->isSigned(), 409, 'This note is signed.');

        $content = $draftNote->handle($appointment, $request->noteFormat(), $request->validated('summary'));
        $request->session()->put(self::DRAFTED.$appointment->ulid, true);   // the server's own record that this note started from a draft
        // what left for the model, logged like any disclosure of patient data
        $recordAuditEvent->handle(AuditAction::Export, $appointment, ['to' => 'note draft model', 'format' => $request->noteFormat()->value]);

        return response()->json(['content' => $content]);
    }

    public function addendum(AddAddendumRequest $request, Appointment $appointment, AddAddendum $addAddendum): RedirectResponse
    {
        abort_unless($appointment->note !== null && NoteAuthor::canWrite($request->user(), $appointment), 403);
        $addAddendum->handle($appointment->note, $request->validated('body'));

        return back()->with('success', 'Addendum added.');
    }

    /**
     * When the note is due, in words, and whether it's late: the clinic gives a provider n days after the session.
     *
     * @return array{due: string, overdue: bool}
     */
    private function dueBy(Appointment $visit, OrganizationSettings $settings): array
    {
        $daysLeft = $settings->note_due_days - (int) $visit->starts_at->diffInDays(now());
        $overdue = $visit->starts_at->lt($settings->noteOverdueBefore());   // the dashboard's rule too (WaitingWork)

        return [
            'due' => match (true) {
                $overdue => 'Overdue by '.trans_choice('{1} 1 day|[2,*] :count days', max(1, -$daysLeft)),
                $daysLeft === 0 => 'Due today',
                default => 'Due in '.trans_choice('{1} 1 day|[2,*] :count days', $daysLeft),
            },
            'overdue' => $overdue,
        ];
    }

    private function wasDrafted(Request $request, Appointment $visit): bool
    {
        return $request->boolean('ai_drafted') || $request->session()->get(self::DRAFTED.$visit->ulid, false);
    }
}
