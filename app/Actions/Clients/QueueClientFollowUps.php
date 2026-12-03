<?php

namespace App\Actions\Clients;

use App\Enums\Actor;
use App\Enums\ClientStage;
use App\Enums\TaskType;
use App\Models\OrganizationSettings;
use App\Models\Patient;
use Illuminate\Database\Eloquent\Builder;

/**
 * Once a day (ClinicChore::QueueClientFollowUps): every client due a follow-up goes to the inbox, so no
 * one drifts off unnoticed. Someone the front desk already tried within the follow-up window (a
 * follow-up done, or closed after three tries) waits for the next window rather than coming straight back.
 */
class QueueClientFollowUps
{
    public function __construct(private ReachOutToClient $reachOut) {}

    public function handle(): int
    {
        $settings = OrganizationSettings::current();
        $days = $settings->follow_up_after_days;
        if ($days === 0 || ! $settings->follow_up_to_inbox) {
            return 0;
        }

        $queued = 0;
        Patient::query()
            ->dueFollowUp($days)
            ->whereDoesntHave('tasks', fn (Builder $q) => $q->where('task_type', TaskType::FollowUpOutreach)
                ->where(fn (Builder $q) => $q->open()->orWhere('completed_at', '>', now()->subDays($days))))
            ->chunkById(200, function ($clients) use (&$queued) {
                foreach ($clients as $client) {
                    $queued += (int) $this->reachOut->handle($client, ClientStage::FollowUp, Actor::System)['is_new'];
                }
            });

        return $queued;
    }
}
