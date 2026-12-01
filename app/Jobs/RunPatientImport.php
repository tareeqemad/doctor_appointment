<?php

namespace App\Jobs;

use App\Actions\Imports\ImportPatients;
use App\Enums\ImportStatus;
use App\Models\DataImport;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** A checked client list becomes charts, off the request (thousands of rows take a while). Ids only. */
class RunPatientImport implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 1800;

    public function __construct(public int $organizationId, public int $importId)
    {
        $this->afterCommit();
    }

    public function handle(TenantContext $tenant, ImportPatients $import): void
    {
        $tenant->enter($this->organizationId);
        $import->handle(DataImport::findOrFail($this->importId));
    }

    /** What was imported stays; the rest can be run again from the import's page. */
    public function failed(Throwable $error): void
    {
        app(TenantContext::class)->enter($this->organizationId);
        DataImport::whereKey($this->importId)->update(['status' => ImportStatus::Failed, 'finished_at' => now()]);
    }
}
