<?php

namespace App\Actions\Clients;

use App\Enums\PatientStatus;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\Patient;
use App\Models\Task;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A client's care has ended, and why (the clinic's ended_care_reasons): the chart turns inactive, any
 * follow-up waiting in the inbox closes, and Patients → Journey counts the reason. Visits still ahead
 * are the clinic's to cancel first, so nothing booked is dropped silently. ResumeCare undoes it.
 */
class EndCare
{
    /** @throws ValidationException when they still have visits ahead */
    public function handle(Patient $client, string $reason): Patient
    {
        $ahead = $client->appointments()->ahead()->count();
        if ($ahead > 0) {
            throw ValidationException::withMessages(['reason' => "They have {$ahead} ".($ahead === 1 ? 'visit' : 'visits').' ahead. Cancel '.($ahead === 1 ? 'it' : 'them').' on the calendar first.']);
        }

        return DB::transaction(function () use ($client, $reason) {
            $client->update(['status' => PatientStatus::Inactive, 'ended_care_on' => now()->toDateString(), 'ended_care_reason' => $reason]);   // audited with the chart

            Task::query()->where('patient_id', $client->id)->where('task_type', TaskType::FollowUpOutreach)->open()->get()
                ->each->update(['status' => TaskStatus::Done, 'completed_at' => now(), 'completed_by_user_id' => auth()->id(), 'resolution' => 'Care ended']);

            return $client;
        });
    }
}
