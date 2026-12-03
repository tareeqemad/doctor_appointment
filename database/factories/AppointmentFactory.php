<?php

namespace Database\Factories;

use App\Enums\Actor;
use App\Enums\AppointmentStatus;
use App\Enums\TypeAudience;
use App\Models\Appointment;
use App\Models\AppointmentType;
use App\Models\Location;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientGroup;
use App\Models\Provider;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A confirmed 30-minute appointment next Monday at 9:00 (clinic time), as if imported (no staff user needed).
 *
 * @extends Factory<Appointment>
 */
class AppointmentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => fn () => Organization::query()->value('id') ?? Organization::factory(),
            'patient_id' => fn (array $attributes) => Patient::factory()->create(['organization_id' => $attributes['organization_id']]),
            'provider_id' => fn (array $attributes) => Provider::factory()->create(['organization_id' => $attributes['organization_id']]),
            'location_id' => fn (array $attributes) => Location::factory()->create(['organization_id' => $attributes['organization_id']]),
            // a type for its people: one person's, or its couple's or family's (the database checks)
            'appointment_type_id' => fn (array $attributes) => AppointmentType::factory()
                ->forPeople(TypeAudience::for(isset($attributes['patient_group_id']) ? PatientGroup::withoutGlobalScopes()->findOrFail($attributes['patient_group_id'])->kind : null))
                ->create(['organization_id' => $attributes['organization_id']]),
            'status' => AppointmentStatus::Confirmed,
            'starts_at' => fn () => now('America/New_York')->next('Monday')->setTime(9, 0)->utc(),
            'ends_at' => fn (array $attributes) => $attributes['starts_at']->copy()->addMinutes(30),
            'booked_by_type' => Actor::System,
        ];
    }
}
