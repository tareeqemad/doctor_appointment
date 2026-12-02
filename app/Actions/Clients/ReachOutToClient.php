<?php

namespace App\Actions\Clients;

use App\Enums\Actor;
use App\Enums\ClientStage;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\Appointment;
use App\Models\Patient;
use App\Models\PatientPhone;
use App\Models\Task;
use App\Models\WorkQueue;
use App\Services\BusinessClock;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Puts a client who needs a nudge in the inbox (Call back) as a follow-up: the inbox already knows
 * how to call, text times, record "no answer" and close after three tries. One open follow-up per
 * client: asking again returns the one that's there.
 */
class ReachOutToClient
{
    /** Working hours the front desk has to reach them. */
    public const REACH_WITHIN_HOURS = 16;

    public function __construct(private BusinessClock $clock) {}

    /** @return array{task: Task, is_new: bool} */
    public function handle(Patient $client, ClientStage $stage, Actor $by = Actor::Staff): array
    {
        $open = Task::query()->open()->where('patient_id', $client->id)->where('task_type', TaskType::FollowUpOutreach)->first();
        if ($open !== null) {
            return ['task' => $open, 'is_new' => false];
        }

        $phone = $client->primaryPhone()->first();

        try {
            return DB::transaction(fn () => ['task' => $this->create($client, $stage, $by, $phone), 'is_new' => true]);
        } catch (UniqueConstraintViolationException) {
            // someone (or the morning run) just made it: that one stands
            return ['task' => Task::query()->open()->where('patient_id', $client->id)->where('task_type', TaskType::FollowUpOutreach)->firstOrFail(), 'is_new' => false];
        }
    }

    private function create(Patient $client, ClientStage $stage, Actor $by, ?PatientPhone $phone): Task
    {
        return Task::create([
            'task_type' => TaskType::FollowUpOutreach,
            'work_queue_id' => WorkQueue::frontDesk()->id,
            'patient_id' => $client->id,
            'title' => match ($stage) {
                ClientStage::Inquiry => 'Reached out, not booked yet',
                default => clinic_words('No :visit booked since the last one'),
            },
            'callback_phone' => $phone?->number,
            'callback_phone_hash' => $phone?->number_hash,
            'status' => TaskStatus::Open,
            'priority' => TaskPriority::Normal,
            'due_at' => $this->clock->dueWithin(self::REACH_WITHIN_HOURS),
            'created_by_type' => $by,
        ]);
    }

    /** They booked (however: the desk, Pulse, online): their open follow-up is done. */
    public function settle(Appointment $visit): void
    {
        Task::query()
            ->where('task_type', TaskType::FollowUpOutreach)
            ->where('patient_id', $visit->patient_id)
            ->open()
            ->get()   // each through the model: audited
            ->each->update(['status' => TaskStatus::Done, 'completed_at' => now(), 'completed_by_user_id' => auth()->id(), 'resolution' => clinic_words('Booked :a_visit')]);
    }
}
