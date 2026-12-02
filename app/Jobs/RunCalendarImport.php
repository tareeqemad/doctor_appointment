<?php

namespace App\Jobs;

use App\Actions\Imports\BookImportedSessions;
use App\Enums\ImportStatus;
use App\Models\DataImport;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** A checked calendar's sessions booked, off the request (hundreds take a while). Ids only. */
class RunCalendarImport implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 1800;

    public function __construct(public int $organizationId, public int $importId)
    {
        $this->afterCommit();
    }

    public function handle(TenantContext $tenant, BookImportedSessions $book): void
    {
        $tenant->enter($this->organizationId);
        $book->handle(DataImport::findOrFail($this->importId));
    }

    /** What was booked stays; the rest is still ready, and Book from the import's page goes on. */
    public function failed(Throwable $error): void
    {
        app(TenantContext::class)->enter($this->organizationId);
        DataImport::whereKey($this->importId)->update(['status' => ImportStatus::Failed, 'finished_at' => now()]);
    }
}
