<?php

namespace Database\Factories;

use App\Models\DiagnosisCode;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientDiagnosis;
use App\Models\Provider;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A client's current diagnosis, made by a provider of their clinic.
 *
 * @extends Factory<PatientDiagnosis>
 */
class PatientDiagnosisFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => fn () => Organization::query()->value('id') ?? Organization::factory(),
            'patient_id' => fn (array $attributes) => Patient::factory()->create(['organization_id' => $attributes['organization_id']]),
            'provider_id' => fn (array $attributes) => Provider::factory()->create(['organization_id' => $attributes['organization_id']]),
            'diagnosis_code_id' => fn () => DiagnosisCode::query()->where('code', 'F41.1')->value('id'),
            'diagnosed_on' => now()->subMonth()->toDateString(),
        ];
    }

    /** The one named first on a superbill. */
    public function primary(): static
    {
        return $this->state(['is_primary' => true]);
    }

    /** By its ICD-10-CM code (F43.10, Z63.0). */
    public function code(string $code): static
    {
        return $this->state(['diagnosis_code_id' => DiagnosisCode::query()->where('code', $code)->value('id')]);
    }
}
