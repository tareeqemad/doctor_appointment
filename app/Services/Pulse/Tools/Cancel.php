<?php

namespace App\Services\Pulse\Tools;

use App\Actions\Appointments\ChangeAppointmentStatus;
use App\Enums\AppointmentStatus;
use App\Enums\CancellationParty;
use App\Models\AgentConversation;
use App\Models\Organization;
use App\Services\Pulse\Schema\Param;

/** Cancel one of the verified caller's own visits; says when the clinic's late-cancellation policy applies. */
class Cancel extends Tool
{
    use KnowsTheCaller;

    public function __construct(private ChangeAppointmentStatus $changeStatus) {}

    public function description(): string
    {
        return "Cancel one of the verified caller's visits (from list_visits). If late_cancellation_policy comes back, tell them.";
    }

    public function parameters(): array
    {
        return [Param::id('appointment')->required()];
    }

    public function changesData(): bool
    {
        return true;
    }

    public function handle(AgentConversation $conversation, array $input): array
    {
        $visit = $this->ownVisit($conversation, $input['appointment']);
        $this->changeStatus->handle($visit, AppointmentStatus::Cancelled, 'patient_request', CancellationParty::Patient);

        $clinic = Organization::current();
        $isLate = $clinic->setting('late_cancel_hours') > 0 && $visit->starts_at->lt(now()->addHours($clinic->setting('late_cancel_hours')));

        return ['cancelled' => true, 'late_cancellation_policy' => $isLate ? $clinic->setting('late_cancel_policy') : null];
    }
}
