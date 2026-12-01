<?php

namespace App\Jobs;

use App\Enums\ClinicChore;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * One clinic's share of a scheduled chore, inside its tenant. Unique per chore and clinic: a clinic
 * still busy with the last run isn't queued again. Never retried: the next run picks up what's left.
 */
class RunClinicChore implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /** Seconds the uniqueness holds at most, if a worker dies mid-run. */
    public int $uniqueFor = 600;

    public function __construct(public ClinicChore $chore, public int $organizationId) {}

    public function uniqueId(): string
    {
        return "{$this->chore->value}:{$this->organizationId}";
    }

    public function handle(TenantContext $tenant): void
    {
        $tenant->enter($this->organizationId);

        $handled = $this->chore->run();
        if ($handled > 0) {
            Log::info('Clinic chore ran', ['chore' => $this->chore->value, 'organization_id' => $this->organizationId, 'handled' => $handled]);
        }
    }
}
