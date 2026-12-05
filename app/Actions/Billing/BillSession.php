<?php

namespace App\Actions\Billing;

use App\Models\Appointment;
use App\Models\AppointmentProcedure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Says what a session is billed as: its codes in order (the main one first, then its add-ons), each with
 * its units and fee. They replace what it had. A session on an issued superbill keeps what was billed:
 * the superbill must be voided first, so the two never disagree.
 */
class BillSession
{
    /**
     * @param  list<array{procedure_code: string, units: int, fee_cents: ?int}>  $procedures
     */
    public function handle(Appointment $session, array $procedures): void
    {
        DB::transaction(function () use ($session, $procedures) {
            Appointment::query()->whereKey($session->id)->lockForUpdate()->first();
            if ($session->isOnIssuedSuperbill()) {
                throw ValidationException::withMessages(['procedures' => clinic_words('This :visit is on an issued superbill: void that superbill first.')]);
            }

            $session->procedures()->delete();
            foreach (array_values($procedures) as $index => $procedure) {
                AppointmentProcedure::create($procedure + ['appointment_id' => $session->id, 'position' => $index + 1]);
            }
        });
    }
}
