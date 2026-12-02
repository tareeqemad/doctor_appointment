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

    public function show(DataImport $import, RecordAuditEvent $audit): Response
    {
        abort_unless($import->entity === ImportEntity::Appointments, 404);
        $audit->handle(AuditAction::View, $import);
        $timezone = Location::findOrFail($import->settings['location_id'])->timezone;
        $rows = $import->rows()->get();
        $checked = $rows->mapWithKeys(fn (DataImportRow $row) => [$row->id => $row->raw_data['checked'] ?? []]);
        $clients = Patient::withTrashed()->with('phones')->whereIn('id', $checked->pluck('patient_id')->filter()->unique())->get()->keyBy('id');
        $types = AppointmentType::all()->keyBy('id');
        $ready = $rows->where('status', ImportRowStatus::Pending);
        $readyClients = $ready->map(fn (DataImportRow $row) => $checked[$row->id]['patient_id'] ?? null)->filter()->unique();

        return Inertia::render('settings/ImportCalendar', [
            'upload' => [
                'id' => $import->id,
                'from' => $import->file_path,
                'status' => $import->status->value,
                'provider' => Provider::find($import->settings['provider_id'])?->display_name,
                'remind' => $import->settings['remind'],
                'counts' => CheckPatientImport::counts($import),
                'replaced_by' => CalendarSessions::newerRead($import),   // a later read of this calendar decides from now on
                // reminders reach only those with a number that takes texts (a list from another system says none agreed)
                'cannot_text' => $readyClients->reject(fn (int $id) => $clients[$id]->phones->contains('can_receive_sms', true))->count(),
                'clients' => $readyClients->count(),
                // what Book does: new sessions, and sessions already here it moves or cancels
                'actions' => $ready->countBy(fn (DataImportRow $row) => $checked[$row->id]['action'] ?? 'book')->all(),
            ],
            'sessions' => $rows->map(function (DataImportRow $row) use ($checked, $clients, $types, $timezone) {
                $found = $checked[$row->id];
                $starts = isset($row->raw_data['starts_at']) ? CarbonImmutable::parse($row->raw_data['starts_at'])->setTimezone($timezone) : null;
                $client = isset($found['patient_id']) ? $clients[$found['patient_id']]?->full_name : null;

                return [
                    'line' => $row->source_row_number,
                    'when' => isset($row->raw_data['ends_at']) ? $starts?->format('D, M j, Y g:i A') : $starts?->format('D, M j, Y'),   // an entry with no time: its day only
                    'minutes' => $starts && isset($row->raw_data['ends_at']) ? (int) $starts->diffInMinutes(CarbonImmutable::parse($row->raw_data['ends_at']), true) : null,
                    'entry' => $row->raw_data['summary'],
                    'client' => $client,
                    'by' => $found['by'] ?? null,   // id | name: how the client was found
                    'type' => isset($found['appointment_type_id']) ? $types[$found['appointment_type_id']]?->name : null,
                    'action' => $found['action'] ?? null,
                    'note' => $found['note'] ?? null,
                    'status' => badge($row->status),
                    'why' => $row->error_message,
                ];
            }),
        ]);
    }

    /** Decide every session again: after a missing client was imported, a clash cleared, care resumed. */
    public function check(DataImport $import, CheckCalendarImport $check): RedirectResponse
    {
        abort_unless($import->entity === ImportEntity::Appointments, 404);
        abort_if($import->status === ImportStatus::Importing, 409, 'It is booking: wait until it is done.');
        abort_if(CalendarSessions::newerRead($import) !== null, 409, 'A newer read of this calendar decides now: check that one.');
        $check->handle($import);

        return back()->with('success', 'Checked again.');
    }

    public function run(DataImport $import): RedirectResponse
    {
        abort_unless($import->entity === ImportEntity::Appointments, 404);
        abort_if(CalendarSessions::newerRead($import) !== null, 409, 'A newer read of this calendar decides now: book from that one.');
        abort_unless($import->rows()->where('status', ImportRowStatus::Pending)->exists(), 422, 'Nothing is ready to book.');
        // one booking at a time: only the request that moves it to "importing" goes on
        $started = DataImport::whereKey($import->id)->where('status', '<>', ImportStatus::Importing)->update(['status' => ImportStatus::Importing, 'started_at' => now()]);
        abort_unless($started === 1, 409, 'It is already booking.');
        RunCalendarImport::dispatch(tenant_id(), $import->id);

        return back()->with('success', clinic_words('Booking the :visits: it runs in the background, and this page shows when it is done.'));
    }
}
