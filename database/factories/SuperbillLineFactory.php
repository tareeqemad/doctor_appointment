<?php

namespace Database\Factories;

use App\Models\Appointment;
use App\Models\Superbill;
use App\Models\SuperbillLine;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A 53-minute office session billed on a superbill, for its client.
 *
 * @extends Factory<SuperbillLine>
 */
class SuperbillLineFactory extends Factory
{
    public function definition(): array
    {
        return [
            'superbill_id' => Superbill::factory(),
            'organization_id' => fn (array $attributes) => Superbill::query()->whereKey($attributes['superbill_id'])->value('organization_id'),
            'appointment_id' => fn (array $attributes) => Appointment::factory()->create([
                'organization_id' => $attributes['organization_id'],
                'patient_id' => Superbill::query()->whereKey($attributes['superbill_id'])->value('patient_id'),
            ]),
            'service_on' => now()->subMonth()->toDateString(),
            'place_of_service' => '11',
            'procedure_code' => '90837',
            'minutes' => 53,
            'fee_cents' => 15000,
            'paid_cents' => 15000,
        ];
    }
}
