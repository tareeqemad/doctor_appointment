<?php

namespace App\Actions\Appointments;

use App\Enums\Actor;
use App\Enums\AppointmentStatus;
use App\Enums\CancellationParty;
use App\Models\AgentConversation;
use App\Models\Appointment;
use App\Models\Provider;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Moves a visit to another time (and maybe another provider), for Pulse, staff and patient links.
 * The patient never ends up with no visit:
 *  - a move that needs no approval (DecideApproval: a confirmed visit keeps its approval with the
 *    same provider and type) replaces the old visit at once;
 *  - a move that needs approval leaves the old visit confirmed; approving the new one cancels the
 *    old (AnswerVisitRequest), declining it keeps the old and tells the patient so.
 * A visit still waiting for approval moves as a new request; the old request is closed.
 */
class MoveAppointment
{
    public function __construct(
        private BookAppointment $bookAppointment,
        private DecideApproval $decideApproval,
        private ChangeAppointmentStatus $changeStatus,
        private VisitRequestTask $requestTask,
    ) {}

    /** @throws ValidationException when the new time can't be booked (taken, not licensed there) */
    public function handle(Appointment $old, Provider $provider, CarbonImmutable $startsAt, Actor $movedBy, ?AgentConversation $conversation = null): Appointment
    {
        return DB::transaction(function () use ($old, $provider, $startsAt, $movedBy, $conversation) {
            $approval = $this->decideApproval->handle($old->appointmentType, $old->patient, $movedBy, $conversation, $old, $provider);
            $keepOldUntilAnswered = $approval['status'] === AppointmentStatus::Requested && $old->status === AppointmentStatus::Confirmed;

            // Freed first (its time may overlap the new one), unless it must stand until the move is answered.
            if (! $keepOldUntilAnswered) {
                $this->requestTask->close($old, 'Moved to another time');
                $this->changeStatus->handle($old, AppointmentStatus::Cancelled, 'patient_request', CancellationParty::Patient);
            }

            return $this->bookAppointment->handle($old->patient, $old->appointmentType, $provider, $old->location, $startsAt, $movedBy, $old->visit_mode, conversation: $conversation, replaces: $old, approval: $approval);
        });
    }
}
