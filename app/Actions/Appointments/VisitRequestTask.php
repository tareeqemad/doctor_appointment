<?php

namespace App\Actions\Appointments;

use App\Enums\Actor;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\Appointment;
use App\Models\Task;
use App\Models\WorkQueue;

/**
 * A visit request is a booking_approval task in the front-desk inbox, tied to its visit: open while
 * it waits for an answer (due_at is the deadline), done once answered, with what happened as its
 * resolution. A visit the clinic's rules approved at once gets a done task too, so every approval,
 * a person's or the rules', is in one place: Approvals, Done today, and the rules' own list.
 */
class VisitRequestTask
{
    /** The request waits for a person, until `$dueAt`. */
    public function open(Appointment $visit, Actor $requestedBy, \DateTimeInterface $dueAt): Task
    {
        return Task::create([
            ...$this->about($visit, $requestedBy),
            'status' => TaskStatus::Open,
            'priority' => TaskPriority::Normal,
            'due_at' => $dueAt,
        ]);
    }

    /** Approved at once by the clinic's rules: recorded as already done, with why. */
    public function approvedByRules(Appointment $visit, Actor $requestedBy): Task
    {
        return Task::create([
            ...$this->about($visit, $requestedBy),
            'status' => TaskStatus::Done,
            'priority' => TaskPriority::Normal,
            'completed_at' => now(),
            'resolution' => "Approved by the clinic's rules: {$visit->auto_approved_because->label()}",
        ]);
    }

    /** The request was answered (by the person signed in, or by the rules when no one is): its task is done. */
    public function close(Appointment $visit, string $resolution): void
    {
        Task::query()
            ->where('task_type', TaskType::BookingApproval)
            ->where('appointment_id', $visit->id)
            ->open()
            ->get()   // each through the model: audited, and its hooks run
            ->each->update(['status' => TaskStatus::Done, 'completed_at' => now(), 'completed_by_user_id' => auth()->id(), 'resolution' => $resolution]);
    }

    /** @return array<string, mixed> */
    private function about(Appointment $visit, Actor $requestedBy): array
    {
        $visit->loadMissing('appointmentType', 'location');

        return [
            'organization_id' => $visit->organization_id,
            'task_type' => TaskType::BookingApproval,
            'work_queue_id' => WorkQueue::frontDesk($visit->organization_id)->id,
            'patient_id' => $visit->patient_id,
            'appointment_id' => $visit->id,
            'title' => "{$visit->appointmentType->name} · {$visit->starts_at->setTimezone($visit->location->timezone)->format('D, M j g:i A')}",
            'created_by_type' => $requestedBy,
        ];
    }
}
