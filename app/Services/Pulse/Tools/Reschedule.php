<?php

namespace App\Services\Pulse\Tools;

use App\Actions\Appointments\BookAppointment;
use App\Actions\Appointments\ChangeAppointmentStatus;
use App\Enums\Actor;
use App\Enums\AppointmentStatus;
use App\Enums\CancellationParty;
use App\Http\Resources\Agent\VisitResource;
use App\Models\AgentConversation;
use App\Models\Provider;
use App\Services\Pulse\Schema\Param;
use App\Services\Pulse\ToolDenied;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** A new time for one of the caller's visits: the new one is booked and the old one cancelled together, or neither. */
class Reschedule extends Tool
{
    use KnowsTheCaller;

    public function __construct(private BookAppointment $bookAppointment, private ChangeAppointmentStatus $changeStatus) {}

    public function description(): string
    {
        return "Move one of the verified caller's visits to a new time from find_slots (same visit type and location). Both happen or neither does.";
    }

    public function parameters(): array
    {
        return [
            Param::id('appointment')->required(),
            Param::dateTime('starts_at')->required()->describe('starts_at exactly as find_slots returned it.'),
            Param::id('provider')->describe('Only to change provider; else the same one.'),
        ];
    }

    public function changesData(): bool
    {
        return true;
    }

    public function handle(AgentConversation $conversation, array $input): array
    {
        $old = $this->ownVisit($conversation, $input['appointment']);
        $provider = isset($input['provider'])
            ? (Provider::where('ulid', $input['provider'])->where('is_active', true)->first() ?? throw new ToolDenied('unknown_provider', 'No such provider.'))
            : $old->provider;

        try {
            $new = DB::transaction(function () use ($conversation, $old, $input, $provider) {
                $this->changeStatus->handle($old, AppointmentStatus::Cancelled, 'patient_request', CancellationParty::Patient);

                return $this->bookAppointment->handle($old->patient, $old->appointmentType, $provider, $old->location, CarbonImmutable::parse($input['starts_at'])->utc(), Actor::Agent, $old->visit_mode, conversation: $conversation, replaces: $old);
            });
        } catch (ValidationException $refused) {
            throw new ToolDenied('not_available', collect($refused->errors())->flatten()->first());
        }

        return (new VisitResource($new))->resolve();
    }
}
