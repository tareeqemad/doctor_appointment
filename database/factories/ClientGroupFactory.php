<?php

namespace Database\Factories;

use App\Enums\ClientGroupKind;
use App\Models\ClientGroup;
use App\Models\Patient;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A couple or family of given people: ClientGroup::factory()->of($main, $partner)->create().
 * (A group is always made with its people: the main contact must be one of them.)
 *
 * @extends Factory<ClientGroup>
 */
class ClientGroupFactory extends Factory
{
    public function definition(): array
    {
        return ['kind' => ClientGroupKind::Couple];
    }

    /** These people, the first being the main contact. */
    public function of(Patient ...$people): static
    {
        return $this
            ->state(['organization_id' => $people[0]->organization_id, 'primary_patient_id' => $people[0]->id])
            ->afterCreating(fn (ClientGroup $group) => $group->addPeople(collect($people)->pluck('id')->all()));
    }

    public function family(): static
    {
        return $this->state(['kind' => ClientGroupKind::Family]);
    }
}
