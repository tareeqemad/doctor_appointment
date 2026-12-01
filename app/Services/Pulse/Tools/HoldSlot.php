<?php

namespace App\Services\Pulse\Tools;

use App\Actions\Appointments\BookAppointment;

/** Keep a time for a few minutes while the caller decides; confirm_hold books it, else it frees itself. */
class HoldSlot extends Book
{
    public function description(): string
    {
        return 'Keep a time from find_slots for '.BookAppointment::HOLD_MINUTES.' minutes while the caller decides (same arguments as book). Then confirm_hold with the appointment it returns; an unconfirmed hold frees itself.';
    }

    protected function holds(): bool
    {
        return true;
    }
}
