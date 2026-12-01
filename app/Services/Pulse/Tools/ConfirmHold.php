<?php

namespace App\Services\Pulse\Tools;

use App\Actions\Appointments\BookAppointment;
use App\Actions\Appointments\TextAboutAppointment;
use App\Enums\AppointmentStatus;
use App\Http\Resources\Agent\VisitResource;
use App\Models\AgentConversation;
use App\Models\Appointment;
use App\Services\Pulse\Schema\Param;
use App\Services\Pulse\ToolDenied;
use Illuminate\Support\Facades\DB;

/** The caller said yes to the time Pulse is holding: it is booked (or requested, when the type needs approval). */
class ConfirmHold extends Tool
{
    public function __construct(private BookAppointment $bookAppointment, private TextAboutAppointment $textAbout) {}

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

            $visit->update($visit->appointmentType->is_staff_approval_required
                ? ['status' => AppointmentStatus::Requested, 'hold_expires_at' => now()->addDay()->min($visit->starts_at)]
                : ['status' => AppointmentStatus::Confirmed, 'hold_expires_at' => null, 'confirmed_at' => now()]);

            $this->bookAppointment->scheduleReminder($visit);
            DB::afterCommit(fn () => $this->textAbout->handle($visit, TextAboutAppointment::BOOKED));

            return (new VisitResource($visit->fresh()))->resolve();
        });
    }
}
