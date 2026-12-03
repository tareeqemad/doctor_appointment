<?php

namespace App\Actions\Texting;

use App\Enums\ConnectionStatus;
use App\Models\OrganizationMessagingAccount;

/** The hourly look at the clinic's Twilio account (ClinicChore::CheckTexting): one that's on or paused, not one still being set up. */
class WatchTexting
{
    public function __construct(private CheckTexting $check) {}

    /** @return int accounts checked (0 or 1) */
    public function handle(): int
    {
        $account = OrganizationMessagingAccount::whereIn('status', [ConnectionStatus::On, ConnectionStatus::Paused])->first();
        if ($account === null) {
            return 0;
        }
        $this->check->handle($account);

        return 1;
    }
}
