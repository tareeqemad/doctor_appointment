<?php

namespace App\Actions\Appointments;

use App\Enums\AppointmentStatus;
use App\Enums\AutoApprovalReason;
use App\Enums\UnansweredRequest;
use App\Models\Appointment;
use App\Models\ClinicSettings;
use Illuminate\Support\Facades\DB;

/**
 * The current clinic's visit requests no one answered within its approval window: answered by the
 * clinic's choice (Settings → Booking: declined with a text asking the patient to call, or approved).
 * One whose visit has already started is only closed (expired): a text then would come too late.
 * A person answering at the same moment wins: each request is locked and checked again first.
 */
class AnswerOverdueRequests
{
    public function __construct(private AnswerVisitRequest $answer) {}

    /** @return int requests answered */
    public function handle(): int
    {
        $choice = ClinicSettings::current()->unanswered_request;
        $handled = 0;

        // In batches: after the job was stopped a clinic can have many at once.
        Appointment::query()
            ->where('status', AppointmentStatus::Requested)
            ->where('hold_expires_at', '<', now())
            ->chunkById(200, function ($overdue) use ($choice, &$handled) {
                foreach ($overdue as $visit) {
                    $handled += (int) DB::transaction(fn () => $this->answer($visit->id, $choice));
                }
            });

        return $handled;
    }

    private function answer(int $id, UnansweredRequest $choice): bool
    {
        $visit = Appointment::whereKey($id)->lockForUpdate()->first();
        if ($visit?->status !== AppointmentStatus::Requested || ! $visit->hold_expires_at?->isPast()) {
            return false;   // answered by a person meanwhile
        }

        match (true) {
            ! $visit->starts_at->isFuture() => $visit->update(['status' => AppointmentStatus::Expired]),
            $choice === UnansweredRequest::Approve => $this->answer->approve($visit, AutoApprovalReason::NoAnswerInTime),
            default => $this->answer->decline($visit),
        };

        return true;
    }
}
