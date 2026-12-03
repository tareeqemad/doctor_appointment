<?php

namespace Database\Factories;

use App\Enums\PatientGroupKind;
use App\Models\PatientGroup;
use App\Models\Patient;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A couple or family of given people: PatientGroup::factory()->of($main, $partner)->create().
 * (A group is always made with its people: the main contact must be one of them.)
 *
 * @extends Factory<PatientGroup>
 */
class PatientGroupFactory extends Factory
{
    public function definition(): array
    {
        return ['kind' => PatientGroupKind::Couple];
    }

    /** These people, the first being the main contact. */
    public function of(Patient ...$people): static
    {
        return $this
            ->state(['organization_id' => $people[0]->organization_id, 'primary_patient_id' => $people[0]->id])
            ->afterCreating(fn (PatientGroup $group) => $group->addPeople(collect($people)->pluck('id')->all()));
    }

    public function family(): static
    {
        return $this->state(['kind' => PatientGroupKind::Family]);
    }
}
