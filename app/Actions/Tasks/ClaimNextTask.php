<?php

namespace App\Actions\Tasks;

use App\Enums\TaskStatus;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * "Next": hands this person the most urgent task they can work now and claims it for them, so two
 * people at the front desk never call the same patient. One they already claimed comes first; rows
 * another person is claiming at the same moment are skipped, not waited on.
 */
class ClaimNextTask
{
    public function handle(User $user): ?Task
    {
        return DB::transaction(function () use ($user) {
            $task = Task::query()
                ->readyFor($user)
                ->orderByRaw('CASE WHEN claimed_by_user_id = ? THEN 0 ELSE 1 END', [$user->id])
                ->mostUrgentFirst()
                ->orderByRaw('due_at NULLS LAST')
                ->orderBy('id')
                ->lock('FOR UPDATE SKIP LOCKED')
                ->first();

            if ($task && $task->claimed_by_user_id !== $user->id) {
                $task->update(['status' => TaskStatus::Claimed, 'claimed_by_user_id' => $user->id, 'claimed_at' => now()]);
            }

            return $task;
        });
    }
}
