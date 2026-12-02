<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Audit\RecordAuditEvent;
use App\Actions\Imports\CheckPatientImport;
use App\Actions\Imports\ReadImportFile;
use App\Enums\AllowedVisitMode;
use App\Enums\AuditAction;
use App\Enums\ImportEntity;
use App\Enums\ImportRowStatus;
use App\Enums\ImportStatus;
use App\Enums\TypeAudience;
use App\Enums\VisitMode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\CheckImportRequest;
use App\Http\Requests\Settings\UploadImportRequest;
use App\Jobs\RunPatientImport;
use App\Models\AppointmentType;
use App\Models\DataImport;
use App\Models\DataImportRow;
use App\Models\ImportColumnMapping;
use App\Models\Location;
use App\Models\Provider;
use App\Support\Imports\PatientImportFields;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Settings → Import: a client list from another system, in three steps: upload it, match its
 * columns (remembered per system), check every row, then import in the background. Showing an
 * import shows client data, so it is audited.
 */
class ImportController extends Controller
{
    /** Problem rows listed on the page (the counts cover all). */
    private const PROBLEMS_SHOWN = 100;

    public function index(): Response
    {
        return Inertia::render('settings/Import', [
            'imports' => DataImport::query()->latest('id')->limit(20)->get()->map(fn (DataImport $import) => [
                'id' => $import->id,
                'url' => $import->entity === ImportEntity::Appointments ? route('settings.import.calendar.show', $import) : route('settings.import.show', $import),
                'what' => $import->entity === ImportEntity::Appointments ? clinic_words(':visits ahead') : clinic_words(':people'),
                'file' => $import->file_path,
                'source' => $import->source_system_name,
                'status' => $import->status->value,
                'status_label' => $import->status->label(),
                'when' => $import->created_at->format('M j, Y g:i A'),
                'counts' => CheckPatientImport::counts($import),
            ]),
            'sources' => ImportColumnMapping::query()->distinct()->orderBy('source_system_name')->pluck('source_system_name'),
            'current' => null,
            // the sessions ahead, from the old calendar: whose calendar, where, and what they are by default
            'calendar' => [
                'providers' => Provider::options(),
                'locations' => Location::where('is_active', true)->orderBy('name')->get()->map(fn (Location $location) => ['value' => $location->ulid, 'label' => $location->name]),
                // each with who offers it; a provider's regular sessions (follow-ups) first, what most of a calendar is
                'types' => AppointmentType::where('is_active', true)->for(TypeAudience::Individual)->with('providers:id,ulid')->orderByRaw("category = 'follow_up' DESC")->orderBy('name')->get()
                    ->map(fn (AppointmentType $type) => ['value' => $type->code, 'label' => $type->name, 'providers' => $type->providers->pluck('ulid'), 'either' => $type->allowed_visit_mode === AllowedVisitMode::Either]),
                'modes' => enum_options(VisitMode::class),
            ],
        ]);
    }

    public function store(UploadImportRequest $request, ReadImportFile $read): RedirectResponse
    {
        $import = $read->handle($request->file('file'), $request->input('source_system'));

        return to_route('settings.import.show', $import);
    }

    public function show(DataImport $import, RecordAuditEvent $audit): Response|RedirectResponse
    {
        if ($import->entity === ImportEntity::Appointments) {
            return to_route('settings.import.calendar.show', $import);
        }
        $audit->handle(AuditAction::View, $import);
        $samples = $import->rows()->limit(3)->get()->pluck('raw_data');
        $headers = array_keys($samples->first() ?? []);
        $saved = ImportColumnMapping::query()->where('source_system_name', $import->source_system_name)->where('entity', ImportEntity::Patients)->pluck('target_field', 'source_column');

        return Inertia::render('settings/Import', [
            'imports' => [],
            'sources' => [],
            'current' => [
                'id' => $import->id,
                'file' => $import->file_path,
                'source' => $import->source_system_name,
                'status' => $import->status->value,
                'status_label' => $import->status->label(),
                'columns' => collect($headers)->map(fn (string $header) => [
                    'header' => $header,
                    'samples' => $samples->pluck($header)->filter()->take(3)->values(),
                    'field' => $saved[$header] ?? PatientImportFields::guess($header),
                ]),
                'counts' => CheckPatientImport::counts($import),
                'checked' => $import->isChecked(),
                'checking' => $import->status === ImportStatus::Validating ? ['done' => $import->settings['done_rows'] ?? 0, 'of' => $import->rows()->count()] : null,
                'check_stopped' => $import->settings['check_stopped'] ?? false,
                'importing' => $import->status === ImportStatus::Importing ? $import->stepProgress() : null,
                'problems' => $import->rows()->whereIn('status', [ImportRowStatus::Failed, ImportRowStatus::Skipped])->limit(self::PROBLEMS_SHOWN)->get()
                    ->map(fn (DataImportRow $row) => ['line' => $row->source_row_number, 'status' => $row->status->value, 'why' => $row->error_message]),
            ],
            'fields' => collect(PatientImportFields::FIELDS)->map(fn ($label, $value) => compact('value', 'label'))->values(),
        ]);
    }

    public function check(CheckImportRequest $request, DataImport $import, CheckPatientImport $check): RedirectResponse
    {
        abort_unless($import->entity === ImportEntity::Patients, 404);
        abort_unless(in_array($import->status, [ImportStatus::Mapping, ImportStatus::Validating], true), 409, 'This list was already imported.');
        abort_unless($check->start($import, $request->input('mapping')), 409, 'It is being checked already: this page shows when it is done.');

        return back()->with('success', 'Checking the list: this page shows when it is done.');
    }

    /** Import what's ready; after a stop halfway, the rest (what was imported stays). */
    public function run(DataImport $import): RedirectResponse
    {
        abort_unless($import->entity === ImportEntity::Patients, 404);
        abort_unless(in_array($import->status, [ImportStatus::Mapping, ImportStatus::Failed], true), 409, 'This list was already imported.');
        abort_unless($import->isChecked() && $import->rows()->where('status', ImportRowStatus::Pending)->exists(), 422, 'Check the list first: nothing is ready to import.');

        $import->update(['status' => ImportStatus::Importing, 'started_at' => now()]);   // at once: the page follows it, and a second click can't run it twice
        RunPatientImport::dispatch(tenant_id(), $import->id);

        return back()->with('success', 'Importing: it runs in the background, and this page shows when it is done.');
    }

    public function destroy(DataImport $import): RedirectResponse
    {
        abort_if($import->status === ImportStatus::Importing, 409, 'Wait until the import finishes.');
        $import->delete();   // its rows (the copy of the list) go with it; imported charts stay

        return to_route('settings.import.index')->with('success', 'Removed the list. Charts it created stay.');
    }
}
