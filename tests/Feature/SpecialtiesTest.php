<?php

namespace Tests\Feature;

use App\Enums\Feature;
use App\Models\Appointment;
use App\Models\AppointmentType;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\ProgressNote;
use App\Models\Provider;
use App\Models\Specialty;
use App\Support\Database\CorePkg;
use App\Support\Tenancy\RowLevelSecurity;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * A clinic offers specialties (data, not code): a sensitive one keeps its notes to its own clinicians,
 * and features come with the specialties that bring them (docs/DATABASE.md, Specialties and features).
 */
class SpecialtiesTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_behavioral_health_note_is_read_only_by_the_clinics_own_psych_providers(): void
    {
        $clinic = Organization::factory()->offering('behavioral_health', 'ophthalmology')->create();
        $therapist = $this->providerWithLogin($clinic, 'behavioral_health');
        $eyeDoctor = $this->providerWithLogin($clinic, 'ophthalmology');
        $therapyNote = $this->noteFor($clinic, $therapist, 'behavioral_health');
        $eyeNote = $this->noteFor($clinic, $eyeDoctor, 'ophthalmology');

        $this->assertSame([$therapyNote->id, $eyeNote->id], $this->notesVisibleTo($clinic, $therapist->user_id), 'The therapist reads both.');
        $this->assertSame([$eyeNote->id], $this->notesVisibleTo($clinic, $eyeDoctor->user_id), 'The eye doctor never reads the therapy note.');
        $this->assertSame([$eyeNote->id], $this->notesVisibleTo($clinic, null), 'Nor do jobs, the agent or staff who are not its clinicians.');
    }

    public function test_a_note_takes_its_specialty_from_its_visit_and_keeps_it(): void
    {
        $clinic = Organization::factory()->offering('behavioral_health', 'ophthalmology')->create();
        $therapist = $this->providerWithLogin($clinic, 'behavioral_health');
        $note = $this->noteFor($clinic, $therapist, 'behavioral_health');

        $this->assertSame(Specialty::idFor('behavioral_health'), $note->refresh()->specialty_id);

        $eyeExam = AppointmentType::factory()->create(['organization_id' => $clinic->id, 'specialty_id' => Specialty::idFor('ophthalmology')]);
        $this->expectException(QueryException::class);
        Appointment::withoutGlobalScopes()->whereKey($note->appointment_id)->update(['appointment_type_id' => $eyeExam->id]);
    }

    public function test_a_clinic_offers_only_its_specialties_and_with_one_nobody_has_to_name_it(): void
    {
        $clinic = Organization::factory()->create();   // behavioral health

        $type = AppointmentType::factory()->create(['organization_id' => $clinic->id, 'specialty_id' => null]);
        $this->assertSame(Specialty::idFor('behavioral_health'), $type->refresh()->specialty_id, 'Its only specialty.');

        $provider = Provider::factory()->create(['organization_id' => $clinic->id]);
        $this->assertSame(['behavioral_health'], $provider->specialties()->pluck('code')->all(), 'A new provider practises it.');

        $this->expectException(QueryException::class);
        AppointmentType::factory()->create(['organization_id' => $clinic->id, 'specialty_id' => Specialty::idFor('cardiology')]);
    }

    public function test_couples_and_groups_come_with_behavioral_health_and_a_clinic_exception_overrides(): void
    {
        $therapy = Organization::factory()->create();
        $eyeCare = Organization::factory()->offering('ophthalmology')->create();

        $this->assertTrue($this->clinicHas($therapy, Feature::SeeingTogether));
        $this->assertFalse($this->clinicHas($eyeCare, Feature::SeeingTogether));

        DB::table('organization_features')->insert(['organization_id' => $eyeCare->id, 'feature' => Feature::SeeingTogether->value, 'is_enabled' => true]);
        $this->assertTrue($this->clinicHas($eyeCare, Feature::SeeingTogether), 'A clinic\'s own exception wins.');
    }

    public function test_an_eye_clinic_has_no_couples_screens(): void
    {
        $eyeCare = Organization::factory()->offering('ophthalmology')->create();
        $this->signInToClinic($eyeCare);
        $patient = Patient::factory()->create(['organization_id' => $eyeCare->id]);

        $this->post(route('patients.groups.store', $patient), ['kind' => 'couple'])->assertNotFound();
    }

    private function providerWithLogin(Organization $clinic, string $specialty): Provider
    {
        $provider = Provider::factory()->create(['organization_id' => $clinic->id, 'user_id' => $this->signInToClinic($clinic)->id]);
        $provider->specialties()->attach(Specialty::idFor($specialty), ['organization_id' => $clinic->id]);

        return $provider;
    }

    private function noteFor(Organization $clinic, Provider $provider, string $specialty): ProgressNote
    {
        $type = AppointmentType::factory()->create(['organization_id' => $clinic->id, 'specialty_id' => Specialty::idFor($specialty)]);
        $visit = Appointment::factory()->create(['organization_id' => $clinic->id, 'provider_id' => $provider->id, 'appointment_type_id' => $type->id, 'starts_at' => now()->subDays(rand(2, 40))->setTime(9, 0), 'ends_at' => fn (array $a) => $a['starts_at']->copy()->addHour()]);

        return ProgressNote::withoutGlobalScopes()->create([
            'organization_id' => $clinic->id, 'appointment_id' => $visit->id, 'patient_id' => $visit->patient_id, 'provider_id' => $provider->id,
            'format' => 'soap', 'content' => ['subjective' => 'x'],
        ]);
    }

    /** @return list<int> the note ids this user reads as the runtime login, in the clinic */
    private function notesVisibleTo(Organization $clinic, ?int $userId): array
    {
        return DB::transaction(function () use ($clinic, $userId) {
            DB::statement('SET LOCAL ROLE '.RowLevelSecurity::RUNTIME_ROLE);
            CorePkg::enterOrganization($clinic->id, untilTransactionEnds: true);
            CorePkg::actAs($userId, untilTransactionEnds: true);

            return DB::table('progress_notes')->orderBy('id')->pluck('id')->all();
        });
    }

    private function clinicHas(Organization $clinic, Feature $feature): bool
    {
        return app(TenantContext::class)->within($clinic->id, fn () => clinic_has($feature));
    }
}
