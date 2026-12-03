<?php

namespace App\Actions\Appointments;

use App\Enums\AppointmentStatus;
use App\Enums\ApprovalCheck;
use App\Enums\AutoApprovalReason;
use App\Enums\TaskType;
use App\Enums\UnansweredRequest;
use App\Models\Appointment;
use App\Models\OrganizationSettings;
use App\Models\Task;
use App\Services\AvailabilityService;
use Illuminate\Support\Facades\DB;

/**
 * The current clinic's visit requests no one answered within its approval window: answered by the
 * clinic's choice (Settings → Booking: other times texted to pick from, declined with a text asking
 * the patient to call, or, for a returning patient held back only by the calendar, approved when the
 * time can still be kept).
 * One whose visit has already started is only closed (expired): a text then would come too late.
 * A person answering at the same moment wins: each request is locked and checked again first.
 */
class AnswerOverdueRequests
{
    public function __construct(private AnswerVisitRequest $answer, private OfferOtherTimes $offerOtherTimes, private VisitRequestTask $requestTask, private AvailabilityService $availability) {}

    /** @return int requests answered */
    public function handle(): int
    {
        $choice = OrganizationSettings::current()->unanswered_request;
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
            $this->requestTask->close($visit, clinic_words("Closed: the :visit is {$visit->status->label()}"));

            return true;
        }

        match (true) {
            ! $visit->starts_at->isFuture() => $this->expire($visit),
            // approved only when nothing about the patient needs a person, and the time can still be kept; else other times, like the default
            $choice === UnansweredRequest::Approve && $this->onlyTheCalendarHeldItBack($visit) && $this->availability->whyNotOpen($visit) === null => $this->answer->approve($visit, AutoApprovalReason::NoAnswerInTime),
            $choice === UnansweredRequest::Decline => $this->answer->decline($visit, unanswered: true),
            default => $this->offerOtherTimes->handle($visit, unanswered: true),
        };

        return true;
    }

    /**
     * "New patients only" checked it, and every check it failed is about the calendar (too many
     * visits ahead), none about the patient: a new patient, an unproven caller, a crisis, or a type
     * where every booking waits ("every booking": no checks) always gets a person, or other times.
     */
    private function onlyTheCalendarHeldItBack(Appointment $visit): bool
    {
        $failed = collect($visit->approval_checks ?? [])->reject(fn (array $check) => $check['passed']);

        return $visit->approval_checks !== null
            && $failed->every(fn (array $check) => ! (ApprovalCheck::tryFrom($check['key'])?->needsAPerson() ?? true));
    }

    /** Its time came with no answer: closed, no text (it would come too late). */
    private function expire(Appointment $visit): void
    {
        $visit->update(['status' => AppointmentStatus::Expired]);
        $this->requestTask->close($visit, clinic_words('Expired: the :visit time came with no answer'));
    }
}
