<?php

namespace App\Jobs;

use App\Actions\Imports\CheckCalendarImport;
use App\Actions\Imports\CheckPatientImport;
use App\Enums\ImportEntity;
use App\Models\DataImport;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * An import's check, off the request: a list of thousands of clients, or a calendar of thousands of
 * sessions, takes longer than a page may wait. The page follows it and shows how far it is. Ids only.
 */
class RunImportCheck implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 1800;

    public function __construct(public int $organizationId, public int $importId)
    {
        $this->afterCommit();
    }

    public function handle(TenantContext $tenant, CheckPatientImport $patients, CheckCalendarImport $calendar): void
    {
        $tenant->enter($this->organizationId);
        $import = DataImport::findOrFail($this->importId);
        $import->entity === ImportEntity::Appointments ? $calendar->handle($import) : $patients->handle($import);
    }

    /** Nothing is decided on a check that stopped: the page says so, and Check runs it again. */
    public function failed(Throwable $error): void
    {
        app(TenantContext::class)->enter($this->organizationId);
        if ($import = DataImport::find($this->importId)) {
            $import->stopChecking();
        }
    }
}
