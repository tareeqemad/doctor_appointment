<?php

namespace App\Actions\Appointments;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;

/**
 * Times Pulse held for a caller who never said yes (the current clinic's): freed once the hold runs
 * out, so they show as open again (a held visit blocks its time, like any booked one).
 */
class ExpireHolds
{
    /** @return int holds expired */
    public function handle(): int
    {
        return Appointment::where('status', AppointmentStatus::Pending)->where('hold_expires_at', '<', now())->update(['status' => AppointmentStatus::Expired]);
    }
}
