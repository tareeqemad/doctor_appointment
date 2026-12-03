<?php

namespace App\Jobs;

use App\Actions\Payments\SyncPaymentCustomers;
use App\Models\OrganizationPaymentAccount;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** A clinic's Stripe customers and their cards, read off the request (hundreds take a while). One at a time per clinic. */
class SyncStripeCustomers implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 1200;

    public function __construct(public int $organizationId)
    {
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return (string) $this->organizationId;
    }

    public function handle(TenantContext $tenant, SyncPaymentCustomers $sync): void
    {
        $tenant->enter($this->organizationId);
        if ($account = OrganizationPaymentAccount::first()) {
            $sync->handle($account);
        }
    }
}
