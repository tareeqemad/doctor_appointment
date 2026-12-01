<?php

namespace App\Actions\Appointments;

use App\Enums\AppointmentStatus;
use App\Enums\CancellationParty;
use App\Models\Appointment;
use Illuminate\Support\Facades\DB;

/** Cancels a visit and every later visit of its series not yet seen, and marks the series stopped. */
class StopAppointmentSeries
{
    public function __construct(private ChangeAppointmentStatus $changeStatus) {}

    /** @return int how many visits were cancelled */
    public function handle(Appointment $from, string $cancellationReason, CancellationParty $cancelledBy): int
    {
        return DB::transaction(function () use ($from, $cancellationReason, $cancelledBy) {
            $visits = $from->series->appointments()
                ->where('starts_at', '>=', $from->starts_at)
                ->whereIn('status', [AppointmentStatus::Requested, AppointmentStatus::Pending, AppointmentStatus::Confirmed])
                ->get();

            foreach ($visits as $visit) {
                $this->changeStatus->handle($visit, AppointmentStatus::Cancelled, $cancellationReason, $cancelledBy);
            }

            $from->series->update(['ended_at' => now()]);

            return $visits->count();
        });
    }
}
