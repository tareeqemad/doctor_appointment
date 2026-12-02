<?php

namespace App\Actions\Texting;

use App\Enums\TextingStatus;
use App\Models\ClinicMessagingAccount;

/** The hourly look at the clinic's Twilio account (ClinicChore::CheckTexting): one that's on or paused, not one still being set up. */
class WatchTexting
{
    public function __construct(private CheckTexting $check) {}

    /** @return int accounts checked (0 or 1) */
    public function handle(): int
    {
        $account = ClinicMessagingAccount::whereIn('status', [TextingStatus::On, TextingStatus::Paused])->first();
        if ($account === null) {
            return 0;
        }
        $this->check->handle($account);

        return 1;
    }
}
