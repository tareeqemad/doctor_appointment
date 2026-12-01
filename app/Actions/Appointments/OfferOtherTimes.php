<?php

namespace App\Actions\Appointments;

use App\Actions\Tasks\TextOpenTimes;
use App\Enums\Actor;
use App\Enums\AppointmentStatus;
use App\Enums\CancellationParty;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\Appointment;
use App\Models\Location;
use App\Models\Provider;
use App\Models\Task;
use App\Models\WorkQueue;
use App\Services\TimesToOffer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A request that won't be kept, answered with other times instead of "please call": the patient gets
 * a few open times for the same visit (with the same provider when they have any, else anyone who
 * offers it) and a link to pick one (TextOpenTimes, on a call-back task that waits for the pick).
 * The request itself is closed.
 *
 * Declined instead when there is nothing to offer: a patient who takes no texts (a person calls:
 * the decline must reach them), no open times, or a move (their first time stands).
 */
class OfferOtherTimes
{
    public function __construct(
        private TimesToOffer $timesToOffer,
        private TextOpenTimes $textOpenTimes,
        private ChangeAppointmentStatus $changeStatus,
        private VisitRequestTask $requestTask,
        private AnswerVisitRequest $answer,
    ) {}

    /**
     * The times it would offer: open times for the same visit, with the same provider when they
     * have any, else anyone who offers it. Shown to the front desk before anything is sent.
     *
     * @return Collection<int, array{provider: Provider, location: Location, starts_at: CarbonImmutable}>
     */
    public function suggestions(Appointment $visit, ?Task $for = null): Collection
    {
        $visit->loadMissing('appointmentType', 'provider');
        $slots = $this->timesToOffer->suggest($visit->appointmentType, $visit->provider, $for);

        return TextOpenTimes::resolve($slots->isNotEmpty() ? $slots : $this->timesToOffer->suggest($visit->appointmentType, null, $for));
    }

    /**
     * @param  Collection<int, array{provider: Provider, location: Location, starts_at: CarbonImmutable}>|null  $times  the ones the front desk kept from the suggestions; null: the suggestions (the clinic's rule, on its own)
     * @return bool true when times were texted, false when it was declined instead
     */
    public function handle(Appointment $visit, bool $unanswered = false, ?Collection $times = null): bool
    {
        $visit->loadMissing('patient', 'appointmentType', 'provider', 'location', 'rescheduledFrom');
        $isMove = $visit->rescheduledFrom?->status === AppointmentStatus::Confirmed;
        if ($isMove || $visit->patient->textablePhone() === null) {
            $this->answer->decline($visit, $unanswered);

            return false;
        }

        return DB::transaction(function () use ($visit, $unanswered, $times) {
            $task = Task::create([
                'organization_id' => $visit->organization_id,
                'task_type' => TaskType::Callback,
                'work_queue_id' => WorkQueue::frontDesk($visit->organization_id)->id,
                'patient_id' => $visit->patient_id,
                'title' => "Picking another time: their request for {$visit->starts_at->setTimezone($visit->location->timezone)->format('D, M j g:i A')} couldn't be kept",
                'status' => TaskStatus::Open,
                'priority' => TaskPriority::Normal,
                'due_at' => now(),
                'created_by_type' => $unanswered ? Actor::System : Actor::Staff,
            ]);

            $times ??= $this->suggestions($visit, $task);
            if ($times->isEmpty()) {
                $task->delete();
                $this->answer->decline($visit, $unanswered);

                return false;
            }

            $this->textOpenTimes->handle($task, $visit->appointmentType, $visit->visit_mode, $times, politely: $unanswered);
            $this->requestTask->close($visit, ($unanswered ? 'No one answered in time: ' : '').'other times texted to pick from');
            $this->changeStatus->handle($visit, AppointmentStatus::Cancelled, 'provider_unavailable', CancellationParty::Clinic);

            return true;
        });
    }
}
