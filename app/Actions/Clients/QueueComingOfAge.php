<?php

namespace App\Actions\Clients;

use App\Enums\Actor;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\Patient;
use App\Models\Task;
use App\Models\WorkQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Once a day (ClinicChore::ComingOfAge): a client with a guardian on file who turned 18 goes to the
 * front desk. From that day the clinic's messages go to them alone (Patient::messagesGoTo) and a
 * guardian's number no longer opens their chart (Patient::scopeOnNumber), so someone asks for their own
 * number, email and consent. Once per client; a missed day is caught up for a while.
 */
class QueueComingOfAge
{
    /** How far back a birthday is still caught up (the chore didn't run, the clinic was paused). */
    public const CATCH_UP_DAYS = 30;

    public function handle(): int
    {
        $adultSince = now()->subYears(Patient::ADULT_AGE)->toDateString();
        $frontDesk = WorkQueue::frontDesk(tenant_id())->id;
        $queued = 0;

        Patient::query()
            ->whereDate('date_of_birth', '<=', $adultSince)
            ->whereDate('date_of_birth', '>', now()->subYears(Patient::ADULT_AGE)->subDays(self::CATCH_UP_DAYS)->toDateString())
            ->whereHas('guardians')
            ->whereDoesntHave('tasks', fn (Builder $q) => $q->where('task_type', TaskType::ComingOfAge))
            ->chunkById(200, function (Collection $clients) use ($frontDesk, &$queued) {
                foreach ($clients as $client) {
                    Task::create([
                        'organization_id' => $client->organization_id,
                        'task_type' => TaskType::ComingOfAge,
                        'work_queue_id' => $frontDesk,
                        'patient_id' => $client->id,
                        'title' => 'Turned 18: messages now go to them alone. Ask for their own number, email and consent to texts.',
                        'status' => TaskStatus::Open,
                        'priority' => TaskPriority::Normal,
                        'due_at' => now()->addDays(3),
                        'created_by_type' => Actor::System,
                    ]);
                    $queued++;
                }
            });

        return $queued;
    }
}
