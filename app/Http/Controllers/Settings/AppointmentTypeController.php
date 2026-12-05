<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Appointments\AnswerVisitRequest;
use App\Enums\AllowedVisitMode;
use App\Enums\AppointmentCategory;
use App\Enums\AppointmentStatus;
use App\Enums\ApprovalPolicy;
use App\Enums\Feature;
use App\Enums\TypeAudience;
use App\Filters\AppointmentTypeFilter;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\AppointmentTypeRequest;
use App\Http\Resources\Settings\AppointmentTypeResource;
use App\Models\Appointment;
use App\Models\AppointmentProcedure;
use App\Models\AppointmentType;
use App\Models\Provider;
use App\Models\Specialty;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Settings → Visit types: what can be booked, how long it takes, who offers it, and what Pulse may book. */
class AppointmentTypeController extends Controller
{
    public function index(): Response
    {
        $filters = AppointmentTypeFilter::current();

        $query = AppointmentType::query()
            ->with(['providers' => fn ($providers) => $providers->orderBy('last_name'), 'specialty:id,code,name'])
            // what a looser approval policy could approve at once (offered when the policy changes)
            ->withCount(['appointments as waiting_requests' => fn ($visits) => $visits->where('status', AppointmentStatus::Requested)->where('starts_at', '>', now())])
            ->withExists('appointments as has_sessions')
            ->filter($filters)
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->orderBy('id');

        return Inertia::render('settings/VisitTypes', [
            'types' => Inertia::scroll(fn () => AppointmentTypeResource::collection(
                (clone $query)->simplePaginate(config('ui.index.per_page'))
            ))->matchOn('data.code'),
            'total' => fn () => $query->count(),
            'filters' => $filters->values(),
            'statuses' => collect(AppointmentTypeFilter::STATUSES)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
            'categories' => enum_options(AppointmentCategory::class),
            'modes' => enum_options(AllowedVisitMode::class),
            // couples and families only where the clinic's specialty sees people together
            'audiences' => clinic_has(Feature::SeeingTogether) ? enum_options(TypeAudience::class) : [['value' => TypeAudience::Individual->value, 'label' => TypeAudience::Individual->label()]],
            // the clinic's specialties: a type names one only when the clinic offers several
            'specialties' => fn () => Specialty::offered()->orderBy('name')->get(['code', 'name'])->map(fn (Specialty $specialty) => ['value' => $specialty->code, 'label' => $specialty->name]),
            'approvalPolicies' => collect(ApprovalPolicy::cases())->map(fn (ApprovalPolicy $policy) => ['value' => $policy->value, 'label' => $policy->label(), 'description' => $policy->description()]),
            'colors' => config('ui.calendar_colors'),
            'procedureCodes' => fn () => constants('procedure_codes'),
            'providers' => fn () => Provider::query()->where('is_active', true)->orderBy('last_name')->get()
                ->map(fn (Provider $provider) => ['value' => $provider->ulid, 'label' => $provider->display_name]),
            'figures' => fn () => [
                ['label' => clinic_words(':Visit types'), 'value' => AppointmentType::count()],
                ['label' => 'Offered', 'value' => AppointmentType::where('is_active', true)->count(), 'tone' => 'success'],
                ['label' => 'Pulse can book', 'value' => AppointmentType::where('is_active', true)->where('can_agent_book', true)->count(), 'tone' => 'primary'],
                // what is offered with no fee: its sessions can't say what a client owes
                ['label' => 'No fee yet', 'value' => $noFee = AppointmentType::where('is_active', true)->whereNull('fee_cents')->count(), 'tone' => $noFee ? 'warning' : 'success'],
            ],
        ]);
    }

    /** Filter form target: remember the filters, then show the list (Post/Redirect/Get). */
    public function filter(Request $request): RedirectResponse
    {
        AppointmentTypeFilter::remember($request);

        return to_route('settings.visit-types.index');
    }

    public function store(AppointmentTypeRequest $request): RedirectResponse
    {
        $type = $this->save(new AppointmentType, $request);

        return back()->with('success', "{$type->name} added.");
    }

    public function update(AppointmentTypeRequest $request, AppointmentType $appointmentType, AnswerVisitRequest $answer): RedirectResponse
    {
        $this->save($appointmentType, $request);

        // now "no approval": the requests already waiting can be approved with it, when the clinic says so
        if ($appointmentType->approval_policy !== ApprovalPolicy::Never || ! $request->boolean('approve_waiting')) {
            return back()->with('success', "{$appointmentType->name} saved.");
        }

        $approved = 0;
        $kept = 0;
        $appointmentType->appointments()->where('status', AppointmentStatus::Requested)->where('starts_at', '>', now())->pluck('id')
            ->each(function (int $id) use ($answer, &$approved, &$kept) {
                DB::transaction(function () use ($id, $answer, &$approved, &$kept) {
                    $visit = Appointment::whereKey($id)->lockForUpdate()->first();
                    if ($visit->status !== AppointmentStatus::Requested) {
                        return;
                    }
                    try {
                        $answer->approve($visit);
                        $approved++;
                    } catch (ValidationException) {
                        $kept++;   // its time can't be kept any more: it stays in Approvals for a person
                    }
                });
            });

        return back()->with('success', "{$appointmentType->name} saved. {$approved} waiting ".($approved === 1 ? 'request' : 'requests').' approved'.($kept ? "; {$kept} stay in Approvals (their time can't be kept)." : '.'));
    }

    /**
     * A code or fee set on a type reaches its sessions that have none yet (booked before it was set),
     * so a clinic that adds its fees later still sees what each session owes: a session billed as
     * nothing gets the type's code as its main one, and that code without a fee gets the type's fee.
     * A session its provider billed otherwise keeps what they said.
     */
    private function billSessionsNotBilledYet(AppointmentType $type): void
    {
        if ($type->procedure_code === null) {
            return;
        }

        AppointmentProcedure::query()->insertUsing(
            ['organization_id', 'appointment_id', 'position', 'procedure_code', 'fee_cents'],
            $type->appointments()->whereDoesntHave('procedures')
                ->selectRaw('organization_id, id, 1, ?, ?', [$type->procedure_code, $type->fee_cents]),
        );
        if ($type->fee_cents !== null) {
            AppointmentProcedure::query()->whereIn('appointment_id', $type->appointments()->select('id'))
                ->where('position', 1)->where('procedure_code', $type->procedure_code)->whereNull('fee_cents')
                ->update(['fee_cents' => $type->fee_cents]);
        }
    }

    private function save(AppointmentType $type, AppointmentTypeRequest $request): AppointmentType
    {
        return DB::transaction(function () use ($type, $request) {
            $type->fill($request->typeAttributes())->save();
            $type->providers()->sync($request->providerIds());
            $this->billSessionsNotBilledYet($type);

            return $type;
        });
    }
}
