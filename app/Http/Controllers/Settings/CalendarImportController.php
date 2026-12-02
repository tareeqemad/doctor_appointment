<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Audit\RecordAuditEvent;
use App\Actions\Imports\BookImportedSessions;
use App\Actions\Imports\CheckPatientImport;
use App\Actions\Imports\ReadCalendarFeed;
use App\Enums\AuditAction;
use App\Enums\ImportEntity;
use App\Enums\ImportRowStatus;
use App\Enums\ImportStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UploadCalendarRequest;
use App\Models\Appointment;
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
 * Settings → Import → sessions ahead from an old calendar: read its feed or file, show each session
 * with who it's with (or why it can't come over), then book the ones that can. Showing it shows
 * clients' names, so it is audited.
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
        $sessions = new CalendarSessions($import);
        $rows = $import->rows()->get();
        $reads = $rows->mapWithKeys(fn (DataImportRow $row) => [$row->id => in_array($row->status, [ImportRowStatus::Pending, ImportRowStatus::Failed], true) ? $sessions->read($row->raw_data) : null]);
        // who each is with: as found now for those still to book, as booked for the rest
        $booked = Appointment::whereIn('id', $rows->where('record_type', 'appointment')->pluck('record_id'))->get(['id', 'patient_id', 'appointment_type_id'])->keyBy('id');
        $whoAndWhat = fn (DataImportRow $row) => $reads[$row->id] ?? ($booked[$row->record_id] ?? null)?->only('patient_id', 'appointment_type_id');
        $clients = Patient::whereIn('id', $rows->map($whoAndWhat)->filter()->pluck('patient_id'))->get()->keyBy('id');
        $types = AppointmentType::all()->keyBy('id');

        return Inertia::render('settings/ImportCalendar', [
            'upload' => [
                'id' => $import->id,
                'from' => $import->file_path,
                'status' => $import->status->value,
                'provider' => Provider::find($import->settings['provider_id'])?->display_name,
                'remind' => $import->settings['remind'],
                'counts' => CheckPatientImport::counts($import),
            ],
            'sessions' => $rows->map(function (DataImportRow $row) use ($whoAndWhat, $clients, $types, $timezone) {
                $read = $whoAndWhat($row);
                $starts = CarbonImmutable::parse($row->raw_data['starts_at'])->setTimezone($timezone);

                return [
                    'line' => $row->source_row_number,
                    'when' => $starts->format('D, M j, Y g:i A'),
                    'minutes' => (int) $starts->diffInMinutes(CarbonImmutable::parse($row->raw_data['ends_at']), true),
                    'entry' => $row->raw_data['summary'],
                    'client' => ($read['patient_id'] ?? null) ? $clients[$read['patient_id']]->full_name : null,
                    'type' => ($read['appointment_type_id'] ?? null) ? $types[$read['appointment_type_id']]->name : null,
                    'status' => badge($row->status),
                    'why' => $row->error_message,
                ];
            }),
        ]);
    }

    public function run(DataImport $import, BookImportedSessions $book): RedirectResponse
    {
        abort_unless($import->entity === ImportEntity::Appointments && $import->status === ImportStatus::Mapping, 409, 'These sessions were already booked.');
        $booked = $book->handle($import);

        return back()->with('success', clinic_words("{$booked} :visits booked on the calendar.").($import->settings['remind'] ? ' Their reminders go out from Vistora.' : ''));
    }
}
