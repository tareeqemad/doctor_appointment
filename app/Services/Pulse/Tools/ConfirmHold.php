<?php

namespace App\Services\Pulse\Tools;

use App\Actions\Appointments\BookAppointment;
use App\Actions\Appointments\DecideApproval;
use App\Actions\Appointments\MessageAboutAppointment;
use App\Actions\Appointments\VisitRequestTask;
use App\Enums\Actor;
use App\Enums\AppointmentStatus;
use App\Enums\MessageKind;
use App\Http\Resources\Agent\VisitResource;
use App\Models\AgentConversation;
use App\Models\Appointment;
use App\Services\Pulse\Schema\Param;
use App\Services\Pulse\ToolDenied;
use Illuminate\Support\Facades\DB;

/** The caller said yes to the time Pulse is holding: it is booked (or requested, when the type's policy asks for approval: DecideApproval). */
class ConfirmHold extends Tool
{
    public function __construct(private BookAppointment $bookAppointment, private MessageAboutAppointment $messageAbout, private DecideApproval $decideApproval, private VisitRequestTask $requestTask) {}

    public function description(): string
    {
        return 'The caller said yes to the time you are holding (hold_slot): book it.';
    }

    public function parameters(): array
    {
        return [Param::id('appointment')->required()->describe('The appointment hold_slot returned.')];
    }

    public function changesData(): bool
    {
        return true;
    }

    public function handle(AgentConversation $conversation, array $input): array
    {
        return DB::transaction(function () use ($conversation, $input) {
            $visit = Appointment::where('ulid', $input['appointment'])->where('agent_conversation_id', $conversation->id)->lockForUpdate()->first()
                ?? throw new ToolDenied('unknown_hold', 'No such hold in this conversation.');

            if ($visit->status !== AppointmentStatus::Pending || $visit->hold_expires_at === null || $visit->hold_expires_at->isPast()) {
                throw new ToolDenied('hold_expired', 'The hold ran out. Find the times again.');
            }

            $approval = $this->decideApproval->handle($visit->appointmentType, $visit->patient, Actor::Agent, $conversation);
            $visit->update($approval['status'] === AppointmentStatus::Requested
                ? ['status' => AppointmentStatus::Requested, 'hold_expires_at' => null, 'approval_checks' => $approval['checks'] ?: null]
                : ['status' => AppointmentStatus::Confirmed, 'hold_expires_at' => null, 'confirmed_at' => now(), 'approved_at' => $approval['because'] ? now() : null, 'auto_approved_because' => $approval['because'], 'approval_checks' => $approval['checks'] ?: null]);
            match (true) {
                $approval['status'] === AppointmentStatus::Requested => $this->requestTask->open($visit, Actor::Agent, $this->decideApproval->deadline($visit)),
                $approval['because'] !== null => $this->requestTask->approvedByRules($visit, Actor::Agent),
                default => null,
            };

            $this->bookAppointment->booked($visit);
            DB::afterCommit(fn () => $this->messageAbout->handle($visit, MessageKind::Booked));

            return (new VisitResource($visit->fresh()))->resolve();
        });
    }
}
