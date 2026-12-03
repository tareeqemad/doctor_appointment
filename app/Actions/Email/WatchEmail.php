<?php

namespace App\Actions\Email;

use App\Enums\ConnectionStatus;
use App\Models\OrganizationEmailAccount;

/** The daily look at the clinic's own mailbox (ClinicChore::CheckEmail): one that's on or paused, not one still being set up. */
class WatchEmail
{
    public function __construct(private CheckEmail $check) {}

    /** @return int mailboxes checked (0 or 1) */
    public function handle(): int
    {
        $account = OrganizationEmailAccount::whereIn('status', [ConnectionStatus::On, ConnectionStatus::Paused])->first();
        if ($account === null) {
            return 0;
        }
        $this->check->handle($account);

        return 1;
    }
}
