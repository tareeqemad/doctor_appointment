<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Audit\RecordAuditEvent;
use App\Actions\Imports\CheckCalendarImport;
use App\Actions\Imports\CheckPatientImport;
use App\Actions\Imports\ReadCalendarFeed;
use App\Enums\AuditAction;
use App\Enums\ImportEntity;
use App\Enums\ImportRowStatus;
use App\Enums\ImportStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UploadCalendarRequest;
use App\Jobs\RunCalendarImport;
use App\Models\AppointmentType;
use App\Models\DataImport;
use App\Models\DataImportRow;
use App\Models\Location;
use App\Models\Patient;
use App\Models\Provider;
use App\Support\Imports\CalendarSessions;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Settings → Import → the sessions ahead from an old calendar: read its feed or file, show each session
 * as its check left it (who it's with and how that was found, what booking will do, or why it can't),
 * check again after fixing something, then book in the background. Showing it shows clients' names,
 * so it is audited.
 */
class CalendarImportController extends Controller
{
    public function store(UploadCalendarRequest $request, ReadCalendarFeed $read): RedirectResponse
    {
        $import = $read->handle($request->file('file'), $request->input('link'), $request->settings());

        return to_route('settings.import.calendar.show', $import);
    }

    public function show(Request $request, DataImport $import, RecordAuditEvent $audit): Response
    {
        abort_unless($import->entity === ImportEntity::Appointments, 404);
        $audit->handle(AuditAction::View, $import);
        $timezone = Location::findOrFail($import->settings['location_id'])->timezone;
        // the list starts on what needs a look (when something does); all of it is one tap away
        $showing = $request->query('show') ?? ($import->rows()->where('status', ImportRowStatus::Failed)->exists() ? 'failed' : 'all');
        $showing = in_array($showing, ['pending', 'failed'], true) ? $showing : 'all';
        $rows = $import->rows()->when($showing !== 'all', fn ($q) => $q->where('status', $showing))->reorder('source_row_number');
        $checking = $import->status === ImportStatus::Validating;

        return Inertia::render('settings/ImportCalendar', [
            'upload' => [
                'id' => $import->id,
                'from' => $import->file_path,
                'status' => $import->status->value,
                'provider' => Provider::find($import->settings['provider_id'])?->display_name,
                'remind' => $import->settings['remind'],
                'counts' => CheckPatientImport::counts($import),
                'checked' => $import->isChecked(),
                'checking' => $checking ? ['done' => $import->settings['done_rows'] ?? 0, 'of' => $import->rows()->where('status', '<>', ImportRowStatus::Imported)->count()] : null,
                'check_stopped' => $import->settings['check_stopped'] ?? false,
                'booking' => $import->status === ImportStatus::Importing ? $import->stepProgress() : null,
                // what Book does, and whom its reminders can reach: as the last check found them
                'summary' => $import->settings['summary'] ?? ['actions' => [], 'clients' => 0, 'cannot_text' => 0],
                'replaced_by' => CalendarSessions::newerRead($import),   // a later read of this calendar decides from now on
            ],
            'showing' => $showing,
            // a page at a time, more as one scrolls (a calendar can hold thousands); none while it's being checked
            'sessions' => Inertia::scroll(function () use ($rows, $checking, $timezone) {
                $page = $rows->when($checking, fn ($q) => $q->whereRaw('false'))->simplePaginate(config('ui.index.per_page'));
                $found = $page->getCollection()->map(fn (DataImportRow $row) => $row->raw_data['checked'] ?? []);
                $clients = Patient::withTrashed()->whereIn('id', $found->pluck('patient_id')->filter()->unique())->get()->keyBy('id');
                $types = AppointmentType::whereIn('id', $found->pluck('appointment_type_id')->filter()->unique())->get()->keyBy('id');

                return $page->through(fn (DataImportRow $row) => $this->session($row, $timezone, $clients, $types));
            })->matchOn('data.line'),
            'total' => fn () => $checking ? 0 : $rows->count(),
        ]);
    }

    /**
     * @param  Collection<int, Patient>  $clients
     * @param  Collection<int, AppointmentType>  $types
     * @return array<string, mixed> one session as its check left it
     */
    private function session(DataImportRow $row, string $timezone, Collection $clients, Collection $types): array
    {
        $found = $row->raw_data['checked'] ?? [];
        $starts = isset($row->raw_data['starts_at']) ? CarbonImmutable::parse($row->raw_data['starts_at'])->setTimezone($timezone) : null;

        return [
            'line' => $row->source_row_number,
            'when' => isset($row->raw_data['ends_at']) ? $starts?->format('D, M j, Y g:i A') : $starts?->format('D, M j, Y'),   // an entry with no time: its day only
            'minutes' => $starts && isset($row->raw_data['ends_at']) ? (int) $starts->diffInMinutes(CarbonImmutable::parse($row->raw_data['ends_at']), true) : null,
            'entry' => $row->raw_data['summary'],
            'client' => isset($found['patient_id']) ? $clients->get($found['patient_id'])?->full_name : null,
            'by' => $found['by'] ?? null,   // id | name: how the client was found
            'type' => isset($found['appointment_type_id']) ? $types->get($found['appointment_type_id'])?->name : null,
            'action' => $found['action'] ?? null,
            'note' => $found['note'] ?? null,
            'status' => badge($row->status),
            'why' => $row->error_message,
        ];
    }

    /** Decide every session again: after a missing client was imported, a clash cleared, care resumed. */
    public function check(DataImport $import, CheckCalendarImport $check): RedirectResponse
    {
        abort_unless($import->entity === ImportEntity::Appointments, 404);
        abort_if(CalendarSessions::newerRead($import) !== null, 409, 'A newer read of this calendar decides now: check that one.');
        abort_unless($check->start($import), 409, 'It is being checked or booked: wait until it is done.');

        return back()->with('success', 'Checking again: this page shows when it is done.');
    }

    public function run(DataImport $import): RedirectResponse
    {
        abort_unless($import->entity === ImportEntity::Appointments, 404);
        abort_if(CalendarSessions::newerRead($import) !== null, 409, 'A newer read of this calendar decides now: book from that one.');
        abort_unless($import->isChecked(), 409, 'Check it first: what booking does is what the check found.');
        abort_unless($import->rows()->where('status', ImportRowStatus::Pending)->exists(), 422, 'Nothing is ready to book.');
        // one at a time, never while it's checked: only the request that moves it to "importing" goes on
        $started = DataImport::whereKey($import->id)->whereNotIn('status', [ImportStatus::Importing, ImportStatus::Validating])->update(['status' => ImportStatus::Importing, 'started_at' => now()]);
        abort_unless($started === 1, 409, 'It is already booking.');
        RunCalendarImport::dispatch(tenant_id(), $import->id);

        return back()->with('success', clinic_words('Booking the :visits: it runs in the background, and this page shows when it is done.'));
    }
}
