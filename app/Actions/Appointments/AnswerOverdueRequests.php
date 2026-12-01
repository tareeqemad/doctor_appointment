<?php

namespace App\Actions\Appointments;

use App\Enums\AppointmentStatus;
use App\Enums\AutoApprovalReason;
use App\Enums\TaskType;
use App\Enums\UnansweredRequest;
use App\Models\Appointment;
use App\Models\ClinicSettings;
use App\Models\Task;
use App\Services\AvailabilityService;
use Illuminate\Support\Facades\DB;

/**
 * The current clinic's visit requests no one answered within its approval window: answered by the
 * clinic's choice (Settings → Booking: other times texted to pick from, declined with a text asking
 * the patient to call, or approved when the time can still be kept).
 * One whose visit has already started is only closed (expired): a text then would come too late.
 * A person answering at the same moment wins: each request is locked and checked again first.
 */
class AnswerOverdueRequests
{
    public function __construct(private AnswerVisitRequest $answer, private OfferOtherTimes $offerOtherTimes, private VisitRequestTask $requestTask, private AvailabilityService $availability) {}

    /** @return int requests answered */
    public function handle(): int
    {
        $choice = ClinicSettings::current()->unanswered_request;
        $handled = 0;

        // Open request tasks past their due time (tasks_open_approvals); in batches: after the job
        // was stopped a clinic can have many at once.
        Task::query()
            ->where('task_type', TaskType::BookingApproval)
            ->open()
            ->where('due_at', '<', now())
            ->chunkById(200, function ($overdue) use ($choice, &$handled) {
                foreach ($overdue as $task) {
                    $handled += (int) DB::transaction(fn () => $this->answer($task->appointment_id, $choice));
                }
            });

        return $handled;
    }

    private function answer(int $appointmentId, UnansweredRequest $choice): bool
    {
        $visit = Appointment::whereKey($appointmentId)->lockForUpdate()->first();
        $task = Task::where('task_type', TaskType::BookingApproval)->where('appointment_id', $appointmentId)->open()->lockForUpdate()->first();
        if ($task === null || ! $task->due_at->isPast()) {
            return false;   // answered by a person meanwhile
        }
        if ($visit->status !== AppointmentStatus::Requested) {
            $this->requestTask->close($visit, "Closed: the visit is {$visit->status->label()}");

            return true;
        }

        match (true) {
            ! $visit->starts_at->isFuture() => $this->expire($visit),
            // approved only when the time can still be kept; else other times, like the default
            $choice === UnansweredRequest::Approve && $this->availability->whyNotOpen($visit) === null => $this->answer->approve($visit, AutoApprovalReason::NoAnswerInTime),
            $choice === UnansweredRequest::Decline => $this->answer->decline($visit, unanswered: true),
            default => $this->offerOtherTimes->handle($visit, unanswered: true),
        };

        return true;
    }

    /** Its time came with no answer: closed, no text (it would come too late). */
    private function expire(Appointment $visit): void
    {
        $visit->update(['status' => AppointmentStatus::Expired]);
        $this->requestTask->close($visit, 'Expired: the visit time came with no answer');
    }
}
