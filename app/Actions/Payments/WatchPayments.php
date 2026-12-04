<?php

namespace App\Actions\Payments;

use App\Models\OrganizationPaymentAccount;

/** The daily look at the clinic's Stripe key (ClinicChore::CheckPayments): what it may still do. */
class WatchPayments
{
    public function __construct(private CheckPayments $check) {}

    /** @return int accounts checked (0 or 1) */
    public function handle(): int
    {
        $account = OrganizationPaymentAccount::first();
        if ($account === null) {
            return 0;
        }
        $this->check->handle($account);

        return 1;
    }
}
