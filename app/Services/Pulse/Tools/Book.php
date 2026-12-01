<?php

namespace App\Services\Pulse\Tools;

use App\Actions\Appointments\BookAppointment;
use App\Actions\Patients\FindOrRegisterPatient;
use App\Enums\Actor;
use App\Enums\AllowedVisitMode;
use App\Enums\ConsentSource;
use App\Enums\VerificationMethod;
use App\Enums\VisitMode;
use App\Http\Resources\Agent\VisitResource;
use App\Models\AgentConversation;
use App\Models\Location;
use App\Models\Patient;
use App\Models\Provider;
use App\Services\Pulse\Schema\Param;
use App\Services\Pulse\ToolDenied;
use App\Support\BlindIndex;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Book a time for the verified caller, or for a new patient whose details Pulse collected. A visit
 * type that needs approval comes back "requested". HoldSlot is the same with a short hold instead.
 */
class Book extends Tool
{
    use KnowsTheCaller;

    public function __construct(private BookAppointment $bookAppointment, private FindOrRegisterPatient $findOrRegister) {}

    public function description(): string
    {
        return 'Book a time from find_slots for the verified caller, or for a new patient (new_patient). Read the time back and get a clear yes first; to keep it while they decide, use hold_slot.';
    }

    public function parameters(): array
    {
        return [
            Param::string('type')->required()->max(20)->describe('Visit type code from clinic_info.'),
            Param::id('provider')->required(),
            Param::id('location')->required(),
            Param::dateTime('starts_at')->required()->describe('starts_at exactly as find_slots returned it.'),
            Param::oneOf('visit_mode', VisitMode::class)->required(),
            Param::string('note')->max(500)->describe('What the caller wants the clinic to know, in their words. Nothing clinical you inferred.'),
            Param::object('new_patient', [
                Param::string('first_name')->required()->max(100),
                Param::string('last_name')->required()->max(100),
                Param::date('date_of_birth')->required()->rule('before:today'),
                Param::phone('phone')->required(),
                Param::string('email')->max(255)->rule('email'),
                Param::oneOf('state', array_keys(config('ui.us_states')))->describe('Where they live (telehealth licensing).'),
                Param::boolean('sms_consent')->describe('They said yes to texts about their visits.'),
            ])->describe('Only for someone not on file: leave out for a verified caller.'),
        ];
    }

    public function changesData(): bool
    {
        return true;
    }

    protected function holds(): bool
    {
        return false;
    }

    public function handle(AgentConversation $conversation, array $input): array
    {
        $type = $this->bookableType($input['type']);
        $mode = VisitMode::from($input['visit_mode']);
        if ($type->allowed_visit_mode !== AllowedVisitMode::Either && $type->allowed_visit_mode->value !== $mode->value) {
            throw new ToolDenied('wrong_visit_mode', "{$type->name} is {$type->allowed_visit_mode->label()} only.");
        }

        $provider = Provider::where('ulid', $input['provider'])->where('is_active', true)->first() ?? throw new ToolDenied('unknown_provider', 'No such provider.');
        $location = Location::where('ulid', $input['location'])->where('is_active', true)->first() ?? throw new ToolDenied('unknown_location', 'No such location.');

        try {
            $visit = DB::transaction(function () use ($conversation, $input, $type, $mode, $provider, $location) {
                $patient = isset($input['new_patient']) ? $this->newPatient($conversation, $input['new_patient']) : $this->verifiedPatient($conversation);

                return $this->bookAppointment->handle($patient, $type, $provider, $location, CarbonImmutable::parse($input['starts_at'])->utc(), Actor::Agent, $mode, $input['note'] ?? null, conversation: $conversation, hold: $this->holds());
            });
        } catch (ValidationException $refused) {
            throw new ToolDenied('not_available', collect($refused->errors())->flatten()->first());   // taken meanwhile, or not licensed there
        }

        return (new VisitResource($visit))->resolve();
    }

    /** @param  array<string, mixed>  $details */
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

        // Only a chart made just now makes the caller "known". Details that match an existing chart
        // book for that chart but prove nothing: anyone with a name, a birth date and a phone number
        // could otherwise read or cancel that patient's visits next.
        // A chart made on this call was made from what the caller said: they are who it says, with
        // nothing to doubt (it holds only what they booked now).
        if ($patient->wasRecentlyCreated) {
            $conversation->update(['patient_id' => $patient->id]);
            $conversation->identityVerifications()->create(['patient_id' => $patient->id, 'method' => VerificationMethod::NameAndDob, 'is_successful' => true, 'risk_signals' => []]);
        }

        return $patient;
    }
}
