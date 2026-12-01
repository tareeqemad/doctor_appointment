<?php

namespace App\Actions\Tasks;

use App\Actions\Messages\TextPatient;
use App\Enums\TaskOutcome;
use App\Enums\TaskStatus;
use App\Models\Location;
use App\Models\Organization;
use App\Models\Task;
use Illuminate\Support\Facades\DB;

/**
 * One tap on how a callback went. Reached and settled: the task closes. No answer: it waits and comes
 * back on its own a little later, and a patient who allows texts is told we tried; after the third
 * try without an answer it closes, so nobody is called forever.
 */
class RecordCallbackOutcome
{
    public const MAX_TRIES = 3;

    public const RETRY_AFTER_HOURS = 2;

    public function __construct(private TextPatient $textPatient) {}

    public function handle(Task $task, TaskOutcome $outcome, ?string $note = null): Task
    {
        return DB::transaction(function () use ($task, $outcome, $note) {
            $task->attempts()->create(['outcome' => $outcome, 'note' => $note]);
            $tries = $task->attempts()->count();

            if ($outcome->closesTask() || $tries >= self::MAX_TRIES) {
                $task->update([
                    'status' => TaskStatus::Done,
                    'completed_at' => now(),
                    'completed_by_user_id' => auth()->id(),
                    'resolution' => $outcome->closesTask() ? trim($outcome->label().'. '.$note, '. ') : 'No answer after '.self::MAX_TRIES.' tries.',
                ]);

                return $task;
            }

            $task->update(['status' => TaskStatus::Waiting, 'claimed_by_user_id' => null, 'claimed_at' => null, 'due_at' => now()->addHours(self::RETRY_AFTER_HOURS)]);

            if ($task->patient) {
                DB::afterCommit(fn () => $this->textPatient->handle($task->patient, $this->missedYou()));
            }

            return $task;
        });
    }

    private function missedYou(): string
    {
        $clinic = Organization::findOrFail(tenant_id());
        $phone = phone_format(Location::where('is_active', true)->whereNotNull('phone')->orderBy('id')->value('phone'));

        return "{$clinic->name}: sorry we missed you. We'll try you again later today".($phone ? ", or call us at {$phone}." : '.');
    }
}
