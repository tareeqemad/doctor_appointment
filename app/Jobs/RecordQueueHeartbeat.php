<?php

namespace App\Jobs;

use App\Support\Platform\SystemHealth;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

/** Queued every minute by the scheduler: when a worker runs it, the console knows the queue is being worked. */
class RecordQueueHeartbeat implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function handle(): void
    {
        Cache::forever(SystemHealth::WORKER_RAN_AT, now()->toIso8601String());
    }
}
