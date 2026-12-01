<?php

namespace App\Services\Pulse;

use App\Actions\Agent\AlertClinician;
use App\Actions\Appointments\BookAppointment;
use App\Actions\Appointments\ChangeAppointmentStatus;
use App\Actions\Appointments\TextAboutAppointment;
use App\Actions\Patients\FindOrRegisterPatient;
use App\Enums\Actor;
use App\Enums\AgentTool;
use App\Enums\AllowedVisitMode;
use App\Enums\AppointmentStatus;
use App\Enums\CancellationParty;
use App\Enums\ConsentSource;
use App\Enums\HandoffMode;
use App\Enums\HandoffReason;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Enums\VisitMode;
use App\Models\AgentConversation;
use App\Models\AgentEscalationRule;
use App\Models\AgentHandoff;
use App\Models\Appointment;
use App\Models\AppointmentType;
use App\Models\Location;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\Provider;
use App\Models\Task;
use App\Models\WorkQueue;
use App\Services\AvailabilityService;
use App\Support\BlindIndex;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * What Pulse can do, one method per tool (AgentTool). Every rule is enforced here, not in Pulse's
 * prompt: who the caller is (nothing about a patient before verify_identity), which visits and hours
 * Pulse may book (can_agent_book), licenses, and that a caller only touches their own visits.
 * Results carry what Pulse needs to speak, never more (minimum necessary).
 */
class PulseToolbox
{
    /** Wrong name / birth date answers allowed in one conversation. */
    public const MAX_IDENTITY_ATTEMPTS = 3;

    /** At most this many times are offered per call to find_slots. */
    private const MAX_SLOTS = 12;

    public function __construct(
        private AvailabilityService $availability,
        private BookAppointment $bookAppointment,
        private ChangeAppointmentStatus $changeStatus,
        private FindOrRegisterPatient $findOrRegister,
        private TextAboutAppointment $textAbout,
        private AlertClinician $alertClinician,
    ) {}

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     *
     * @throws ToolDenied
     */
    public function run(AgentTool $tool, AgentConversation $conversation, array $arguments): array
    {
        return match ($tool) {
            AgentTool::ClinicInfo => $this->clinicInfo(),
            AgentTool::FindPatient => $this->findPatient($conversation),
            AgentTool::VerifyIdentity => $this->verifyIdentity($conversation, $arguments),
            AgentTool::ListVisits => $this->listVisits($conversation),
            AgentTool::FindSlots => $this->findSlots($arguments),
            AgentTool::HoldSlot => $this->book($conversation, $arguments, hold: true),
            AgentTool::Book => isset($arguments['hold']) ? $this->confirmHold($conversation, $arguments) : $this->book($conversation, $arguments, hold: false),
            AgentTool::Cancel => $this->cancel($conversation, $arguments),
            AgentTool::Reschedule => $this->reschedule($conversation, $arguments),
            AgentTool::Handoff => $this->handoff($conversation, $arguments),
        };
    }

    /** The clinic, its sites and what Pulse may book: everything it may say without knowing the caller. */
    private function clinicInfo(): array
    {
        $clinic = Organization::findOrFail(tenant_id());

        return [
            'clinic' => $clinic->name,
            'locations' => Location::where('is_active', true)->orderBy('name')->get()->map(fn (Location $l) => [
                'id' => $l->ulid, 'name' => $l->name, 'phone' => phone_format($l->phone), 'timezone' => $l->timezone,
                'address' => collect([$l->address_line1, $l->address_line2, trim("{$l->city}, {$l->state} {$l->postal_code}", ', ')])->filter()->implode(', '),
            ])->all(),
            'visit_types' => AppointmentType::where('is_active', true)->where('can_agent_book', true)->orderBy('name')->get()->map(fn (AppointmentType $t) => [
                'code' => $t->code, 'name' => $t->name, 'minutes' => $t->default_duration_minutes, 'category' => $t->category->value,
                'modes' => $t->allowed_visit_mode === AllowedVisitMode::Either ? ['in_person', 'telehealth'] : [$t->allowed_visit_mode->value],
                'needs_staff_approval' => $t->is_staff_approval_required,
            ])->all(),
            'late_cancellation' => $clinic->setting('late_cancel_hours') > 0 ? ['hours' => $clinic->setting('late_cancel_hours'), 'policy' => $clinic->setting('late_cancel_policy')] : null,
            // Pulse takes no live calls until a clinician approved every crisis rule (Settings → Pulse safety).
            'safety_ready' => AgentEscalationRule::crisisRulesApproved(),
            'safety_rules' => AgentEscalationRule::where('is_active', true)->whereNotNull('approved_at')->orderBy('id')->get()->map(fn (AgentEscalationRule $rule) => [
                'rule' => $rule->ulid, 'name' => $rule->name, 'kind' => $rule->rule_type->value, 'action' => $rule->action->value,
                'when' => $rule->match_definition['description'] ?? '', 'examples' => $rule->match_definition['examples'] ?? [], 'guidance' => $rule->match_definition['guidance'] ?? [], 'script' => $rule->script_text,
            ])->all(),
        ];
    }

    /** Whether the number calling is on file (a count only: who it is waits for verify_identity). */
    private function findPatient(AgentConversation $conversation): array
    {
        $count = $conversation->caller_phone_hash
            ? Patient::whereHas('phones', fn ($q) => $q->where('number_hash', $conversation->caller_phone_hash))->count()
            : 0;

        return ['known_number' => $count > 0, 'patients_on_number' => $count];
    }

    /** Name and date of birth must match exactly one chart (on the calling number when there is one). */
    private function verifyIdentity(AgentConversation $conversation, array $arguments): array
    {
        $input = $this->validate($arguments, [
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'date_of_birth' => ['required', 'date_format:Y-m-d'],
        ]);

        $failures = $conversation->identityVerifications()->where('is_successful', false)->count();
        if ($failures >= self::MAX_IDENTITY_ATTEMPTS) {
            throw new ToolDenied('identity_locked', 'Too many tries. Offer a callback from the clinic (handoff with reason identity_failed).');
        }

        $matches = Patient::query()
            ->whereDate('date_of_birth', $input['date_of_birth'])
            ->whereRaw('lower(last_name) = ?', [Str::lower(trim($input['last_name']))])
            ->where(fn ($q) => $q->whereRaw('lower(first_name) = ?', [Str::lower(trim($input['first_name']))])->orWhereRaw('lower(preferred_name) = ?', [Str::lower(trim($input['first_name']))]))
            ->when($conversation->caller_phone_hash, fn ($q) => $q->orderByRaw('EXISTS (SELECT 1 FROM patient_phones p WHERE p.patient_id = patients.id AND p.number_hash = ?) DESC', [$conversation->caller_phone_hash]))
            ->limit(2)
            ->get();

        $patient = $matches->count() === 1 ? $matches->first() : null;
        $conversation->identityVerifications()->create(['patient_id' => $patient?->id, 'method' => 'name_and_dob', 'is_successful' => $patient !== null]);

        if ($patient === null) {
            return ['verified' => false, 'attempts_left' => self::MAX_IDENTITY_ATTEMPTS - $failures - 1];
        }

        $conversation->update(['patient_id' => $patient->id]);

        return ['verified' => true, 'first_name' => $patient->preferred_name ?: $patient->first_name];
    }

    private function listVisits(AgentConversation $conversation): array
    {
        $patient = $this->verifiedPatient($conversation);

        return ['visits' => $patient->appointments()
            ->with('appointmentType', 'provider', 'location')
            ->whereIn('status', [AppointmentStatus::Confirmed, AppointmentStatus::Requested])
            ->where('starts_at', '>', now())
            ->orderBy('starts_at')
            ->limit(10)
            ->get()
            ->map(fn (Appointment $visit) => $this->describe($visit))
            ->all()];
    }

    private function findSlots(array $arguments): array
    {
        $input = $this->validate($arguments, [
            'type' => ['required', 'string'],
            'from_date' => ['required', 'date_format:Y-m-d'],
            'days' => ['nullable', 'integer', 'between:1,14'],
            'provider' => ['nullable', 'string'],
            'location' => ['nullable', 'string'],
            'part_of_day' => ['nullable', Rule::in(['morning', 'afternoon', 'evening'])],
        ]);

        $type = $this->bookableType($input['type']);
        $location = isset($input['location']) ? Location::where('ulid', $input['location'])->where('is_active', true)->first() : null;
        $providers = isset($input['provider']) ? Provider::where('ulid', $input['provider'])->get() : null;
        $zone = $location?->timezone ?? Location::where('is_active', true)->value('timezone') ?? 'America/New_York';
        $from = CarbonImmutable::parse($input['from_date'], $zone)->startOfDay();

        $slots = $this->availability->slots($type, $from, $from->addDays($input['days'] ?? 3), Actor::Agent, $providers, $location);
        $names = Provider::whereIn('id', $slots->pluck('provider_id')->unique())->get()->keyBy('id');
        $sites = Location::whereIn('id', $slots->pluck('location_id')->unique())->get()->keyBy('id');

        return ['slots' => $slots
            ->filter(fn (array $slot) => match ($input['part_of_day'] ?? null) {
                'morning' => (int) $slot['starts_at']->setTimezone($sites[$slot['location_id']]->timezone)->format('G') < 12,
                'afternoon' => in_array((int) $slot['starts_at']->setTimezone($sites[$slot['location_id']]->timezone)->format('G'), range(12, 16), true),
                'evening' => (int) $slot['starts_at']->setTimezone($sites[$slot['location_id']]->timezone)->format('G') >= 17,
                default => true,
            })
            ->take(self::MAX_SLOTS)
            ->map(fn (array $slot) => [
                'starts_at' => $slot['starts_at']->toIso8601String(),
                'says' => $slot['starts_at']->setTimezone($sites[$slot['location_id']]->timezone)->format('l, F j \a\t g:i A'),
                'provider' => $names[$slot['provider_id']]->ulid,
                'provider_name' => "{$names[$slot['provider_id']]->first_name} {$names[$slot['provider_id']]->last_name}",
                'location' => $sites[$slot['location_id']]->ulid,
            ])->values()->all()];
    }

    /** Book (or hold) a time for the verified caller, or for a new patient whose details Pulse collected. */
    private function book(AgentConversation $conversation, array $arguments, bool $hold): array
    {
        $input = $this->validate($arguments, [
            'type' => ['required', 'string'],
            'provider' => ['required', 'string'],
            'location' => ['required', 'string'],
            'starts_at' => ['required', 'date'],
            'visit_mode' => ['required', Rule::enum(VisitMode::class)],
            'note' => ['nullable', 'string', 'max:500'],
            'new_patient' => ['nullable', 'array'],
            'new_patient.first_name' => ['required_with:new_patient', 'string', 'max:100'],
            'new_patient.last_name' => ['required_with:new_patient', 'string', 'max:100'],
            'new_patient.date_of_birth' => ['required_with:new_patient', 'date_format:Y-m-d', 'before:today'],
            'new_patient.phone' => ['required_with:new_patient', 'string'],
            'new_patient.email' => ['nullable', 'email'],
            'new_patient.state' => ['nullable', Rule::in(array_keys(config('ui.us_states')))],
            'new_patient.sms_consent' => ['boolean'],
        ]);

        $type = $this->bookableType($input['type']);
        $mode = VisitMode::from($input['visit_mode']);
        if ($type->allowed_visit_mode !== AllowedVisitMode::Either && $type->allowed_visit_mode->value !== $mode->value) {
            throw new ToolDenied('wrong_visit_mode', "{$type->name} is {$type->allowed_visit_mode->label()} only.");
        }

        $provider = Provider::where('ulid', $input['provider'])->first() ?? throw new ToolDenied('unknown_provider', 'No such provider.');
        $location = Location::where('ulid', $input['location'])->where('is_active', true)->first() ?? throw new ToolDenied('unknown_location', 'No such location.');

        $visit = DB::transaction(function () use ($conversation, $input, $type, $mode, $provider, $location, $hold) {
            $patient = isset($input['new_patient']) ? $this->newPatient($conversation, $input['new_patient']) : $this->verifiedPatient($conversation);

            return $this->bookAppointment->handle($patient, $type, $provider, $location, CarbonImmutable::parse($input['starts_at'])->utc(), Actor::Agent, $mode, $input['note'] ?? null, conversation: $conversation, hold: $hold);
        });

        return $this->describe($visit) + ($hold ? ['hold_expires_at' => $visit->hold_expires_at->toIso8601String()] : []);
    }

    /** The caller said yes to the time Pulse is holding. */
    private function confirmHold(AgentConversation $conversation, array $arguments): array
    {
        $visit = Appointment::where('ulid', $arguments['hold'])->where('agent_conversation_id', $conversation->id)->first()
            ?? throw new ToolDenied('unknown_hold', 'No such hold in this conversation.');

        if ($visit->status !== AppointmentStatus::Pending || $visit->hold_expires_at->isPast()) {
            throw new ToolDenied('hold_expired', 'The hold ran out. Find the times again.');
        }

        $type = $visit->appointmentType;
        $visit->update($type->is_staff_approval_required
            ? ['status' => AppointmentStatus::Requested, 'hold_expires_at' => now()->addDay()->min($visit->starts_at)]
            : ['status' => AppointmentStatus::Confirmed, 'hold_expires_at' => null, 'confirmed_at' => now()]);

        $this->bookAppointment->scheduleReminder($visit);
        DB::afterCommit(fn () => $this->textAbout->handle($visit, TextAboutAppointment::BOOKED));

        return $this->describe($visit->fresh());
    }

    private function cancel(AgentConversation $conversation, array $arguments): array
    {
        $visit = $this->ownVisit($conversation, $arguments['appointment'] ?? null);
        $this->changeStatus->handle($visit, AppointmentStatus::Cancelled, 'patient_request', CancellationParty::Patient);

        $clinic = Organization::findOrFail(tenant_id());
        $isLate = $clinic->setting('late_cancel_hours') > 0 && $visit->starts_at->lt(now()->addHours($clinic->setting('late_cancel_hours')));

        return ['cancelled' => true, 'late_cancellation_policy' => $isLate ? $clinic->setting('late_cancel_policy') : null];
    }

    /** A new time for one of the caller's visits: the new one is booked and the old one cancelled together. */
    private function reschedule(AgentConversation $conversation, array $arguments): array
    {
        $old = $this->ownVisit($conversation, $arguments['appointment'] ?? null);
        $input = $this->validate($arguments, [
            'starts_at' => ['required', 'date'],
            'provider' => ['nullable', 'string'],
        ]);
        $provider = isset($input['provider']) ? Provider::where('ulid', $input['provider'])->firstOrFail() : $old->provider;

        $new = DB::transaction(function () use ($conversation, $old, $input, $provider) {
            $this->changeStatus->handle($old, AppointmentStatus::Cancelled, 'patient_request', CancellationParty::Patient);

            return $this->bookAppointment->handle($old->patient, $old->appointmentType, $provider, $old->location, CarbonImmutable::parse($input['starts_at'])->utc(), Actor::Agent, $old->visit_mode, conversation: $conversation, replaces: $old);
        });

        return $this->describe($new);
    }

    /**
     * Someone on the clinic's side takes over: a task in their inbox (a crisis is stat). A caller who
     * already has an open task (same patient or same callback number, this week) is added to it
     * rather than getting a second one; a crisis makes it stat.
     */
    private function handoff(AgentConversation $conversation, array $arguments): array
    {
        $input = $this->validate($arguments, [
            'reason' => ['required', Rule::enum(HandoffReason::class)],
            'summary' => ['required', 'string', 'max:500'],
            'callback_phone' => ['nullable', 'string', 'max:20'],
            'rule' => ['nullable', 'string'],
        ]);
        $reason = HandoffReason::from($input['reason']);
        $rule = isset($input['rule']) ? AgentEscalationRule::firstWhere('ulid', $input['rule']) : null;
        $callback = isset($input['callback_phone']) ? BlindIndex::normalizePhone($input['callback_phone']) : null;

        $isCrisis = $reason === HandoffReason::RedFlag;
        $callbackHash = $callback ? BlindIndex::phone($callback) : null;

        $task = ($conversation->patient_id || $callbackHash) ? Task::query()
            ->where('task_type', TaskType::AgentHandoff)
            ->whereIn('status', [TaskStatus::Open, TaskStatus::Claimed, TaskStatus::Waiting])
            ->where('created_at', '>=', now()->subWeek())
            ->where(fn ($q) => $q
                ->when($conversation->patient_id, fn ($q, $id) => $q->orWhere('patient_id', $id))
                ->when($callbackHash, fn ($q, $hash) => $q->orWhere('callback_phone_hash', $hash)))
            ->first() : null;

        if ($task) {
            $task->comments()->create(['body' => "Called again: {$input['summary']}"]);
            $calledBackWhileWeWaited = $task->status === TaskStatus::Waiting;
            $task->update(array_filter([
                'priority' => $isCrisis ? TaskPriority::Stat : null,
                'due_at' => $isCrisis || $calledBackWhileWeWaited ? now() : null,
                'status' => $calledBackWhileWeWaited ? TaskStatus::Open : null,
                'patient_id' => $task->patient_id ?? $conversation->patient_id,
            ]));
        } else {
            $task = Task::create([
                'task_type' => TaskType::AgentHandoff,
                'work_queue_id' => WorkQueue::frontDesk()->id,
                'patient_id' => $conversation->patient_id,
                'title' => Str::limit($input['summary'], 200),
                'callback_phone' => $callback,
                'callback_phone_hash' => $callbackHash,
                'status' => TaskStatus::Open,
                'priority' => $isCrisis ? TaskPriority::Stat : TaskPriority::High,
                'due_at' => $isCrisis ? now() : now()->addHours(4),
                'created_by_type' => Actor::Agent,
            ]);
        }

        AgentHandoff::create([
            'agent_conversation_id' => $conversation->id,
            'task_id' => $task->id,
            'handoff_mode' => HandoffMode::Callback,
            'reason_code' => $reason,
            'agent_escalation_rule_id' => $rule?->id,
        ]);

        $alerted = $reason === HandoffReason::RedFlag && $this->alertClinician->handle(
            Organization::findOrFail(tenant_id()), $rule, $callback, $conversation->location?->timezone ?? Location::where('is_active', true)->value('timezone') ?? 'America/New_York',
        );

        return ['task' => $task->ulid, 'mode' => HandoffMode::Callback->value, 'clinician_alerted' => $alerted];
    }

    private function verifiedPatient(AgentConversation $conversation): Patient
    {
        return $conversation->patient ?? throw new ToolDenied('not_verified', 'Verify who is calling first (verify_identity).');
    }

    /** One of the verified caller's own upcoming visits. */
    private function ownVisit(AgentConversation $conversation, ?string $ulid): Appointment
    {
        $patient = $this->verifiedPatient($conversation);

        $visit = $patient->appointments()->where('ulid', (string) $ulid)->first() ?? throw new ToolDenied('unknown_appointment', 'That visit is not one of this caller\'s.');
        if (! $visit->status->canBecome(AppointmentStatus::Cancelled) || $visit->starts_at->isPast()) {
            throw new ToolDenied('visit_closed', 'That visit can no longer be changed.');
        }

        return $visit;
    }

    private function bookableType(string $code): AppointmentType
    {
        return AppointmentType::where('code', Str::upper($code))->where('is_active', true)->where('can_agent_book', true)->first()
            ?? throw new ToolDenied('type_not_bookable', 'Pulse can\'t book that visit type. Offer a callback.');
    }

    private function newPatient(AgentConversation $conversation, array $details): Patient
    {
        $patient = $this->findOrRegister->handle([
            'first_name' => Str::squish($details['first_name']),
            'last_name' => Str::squish($details['last_name']),
            'date_of_birth' => $details['date_of_birth'],
            'phone' => BlindIndex::normalizePhone($details['phone']),
            'email' => $details['email'] ?? null,
            'state' => $details['state'] ?? null,
            'sms_consent' => (bool) ($details['sms_consent'] ?? false),
        ], ConsentSource::Agent);

        $conversation->update(['patient_id' => $patient->id]);

        return $patient;
    }

    /** What Pulse says about a visit. */
    private function describe(Appointment $visit): array
    {
        $visit->loadMissing('appointmentType', 'provider', 'location');

        return [
            'appointment' => $visit->ulid,
            'status' => $visit->status->value,
            'says' => $visit->starts_at->setTimezone($visit->location->timezone)->format('l, F j \a\t g:i A'),
            'visit_type' => $visit->appointmentType->name,
            'provider_name' => "{$visit->provider->first_name} {$visit->provider->last_name}",
            'location_name' => $visit->location->name,
            'visit_mode' => $visit->visit_mode->value,
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>  $rules
     * @return array<string, mixed>
     */
    private function validate(array $arguments, array $rules): array
    {
        $validator = Validator::make($arguments, $rules);
        if ($validator->fails()) {
            throw new ToolDenied('invalid_arguments', $validator->errors()->first());
        }

        return $validator->validated();
    }
}
