<?php

namespace App\Actions\Clients;

use App\Actions\Appointments\ChangeAppointmentStatus;
use App\Enums\AppointmentStatus;
use App\Enums\Attendance;
use App\Enums\CancellationParty;
use App\Enums\PatientStatus;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\Appointment;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\Task;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A client's care has ended, and why (the clinic's ended_care_reasons): the chart turns inactive, any
 * follow-up waiting in the inbox closes, and Patients → Journey counts the reason. Visits still ahead
 * are never dropped silently: the person says to cancel them too, or it's refused. ResumeCare undoes it.
 */
class EndCare
{
    public function __construct(private ChangeAppointmentStatus $changeStatus) {}

    /**
     * @param  Task|null  $from  the inbox item it was decided on (a call back, say): done with the reason too
     * @param  bool  $cancelVisitsAhead  the person asked: their visits still ahead are cancelled with it (by the clinic)
     *
     * @throws ValidationException when they still have visits ahead and no one said to cancel them
     */
    public function handle(Patient $client, string $reason, ?Task $from = null, bool $cancelVisitsAhead = false): Patient
    {
        $sessions = $client->sessions()->ahead()->where('appointment_attendees.attendance', Attendance::Expected)->orderBy('appointments.starts_at')->get();
        // sessions with a partner or family are theirs too: changed on purpose, from the couple's page
        $together = $sessions->whereNotNull('client_group_id')->count();
        if ($together > 0) {
            throw ValidationException::withMessages(['cancel_visits' => trans_choice('They have :count session|They have :count sessions', $together).' with others ahead: move or cancel those first.']);
        }
        $ahead = $sessions;
        if ($ahead->isNotEmpty() && ! $cancelVisitsAhead) {
            throw ValidationException::withMessages(['cancel_visits' => "They have {$ahead->count()} ".($ahead->count() === 1 ? 'visit' : 'visits').' ahead.']);
        }

        return DB::transaction(function () use ($client, $reason, $from, $ahead) {
            // the clinic closes the file: its cancellations, never a late cancellation charged to the client
            $ahead->each(fn (Appointment $visit) => $this->changeStatus->handle($visit, AppointmentStatus::Cancelled, 'other', CancellationParty::Clinic));

            // the clinic's day; audited with the chart
            $client->update(['status' => PatientStatus::Inactive, 'ended_care_on' => now(Organization::current()->timezone)->toDateString(), 'ended_care_reason' => $reason]);

            Task::query()->where('patient_id', $client->id)->open()
                ->where(fn ($q) => $q->where('task_type', TaskType::FollowUpOutreach)->when($from, fn ($q) => $q->orWhere('id', $from->id)))
                ->get()
                ->each->update(['status' => TaskStatus::Done, 'completed_at' => now(), 'completed_by_user_id' => auth()->id(), 'resolution' => 'Care ended: '.(collect(constants('ended_care_reasons'))->firstWhere('value', $reason)['label'] ?? $reason)]);

            return $client;
        });
    }
}
