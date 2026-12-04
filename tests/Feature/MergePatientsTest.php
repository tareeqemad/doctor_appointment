<?php

namespace Tests\Feature;

use App\Actions\Appointments\MessageAboutAppointment;
use App\Actions\Appointments\VisitRequestTask;
use App\Actions\Patients\MergePatients;
use App\Enums\Actor;
use App\Enums\AppointmentStatus;
use App\Enums\MessageKind;
use App\Models\Appointment;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientAccessToken;
use App\Models\PatientMessage;
use App\Models\Task;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Two charts that are one person: found, merged by a person (or set aside), nothing lost. */
class MergePatientsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $clinic;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clinic = Organization::factory()->create(['name' => 'Calm Mind']);
        $this->signInToClinic($this->clinic);
    }

    private function chart(string $first, string $phone): Patient
    {
        $patient = Patient::factory()->for($this->clinic)->create(['first_name' => $first, 'last_name' => 'Lee', 'date_of_birth' => '1990-04-12']);
        $patient->phones->each->update(['number' => $phone, 'can_receive_sms' => true]);   // through the model: it keeps the number's blind index

        return $patient->refresh();
    }

    public function test_every_table_naming_a_patient_is_either_moved_or_kept_by_a_merge(): void
    {
        $tables = collect(DB::select("SELECT table_name FROM information_schema.columns WHERE column_name = 'patient_id' AND table_schema = 'public'"))
            ->pluck('table_name')
            ->reject(fn (string $table) => str_starts_with($table, 'audit_logs_'))   // partitions of audit_logs
            ->sort()->values();

        $this->assertSame([], $tables->diff([...MergePatients::MOVES, ...MergePatients::FOLLOW_THEIR_VISIT, ...MergePatients::MOVED_BY_THE_DATABASE, ...MergePatients::STAYS])->values()->all(), 'A new table names a patient: add it to MergePatients::MOVES, ::FOLLOW_THEIR_VISIT or ::STAYS.');
    }

    public function test_possible_duplicates_are_shown_and_can_be_set_aside(): void
    {
        $this->chart('Jordan', '+18015550142');
        $this->chart('Jordon', '+18015550199');   // a typo in the first name
        Patient::factory()->for($this->clinic)->create(['last_name' => 'Lee', 'date_of_birth' => '1985-01-01']);   // another birthday: not suggested

        $this->get('/patients')->assertInertia(fn (Assert $page) => $page->where('possibleDuplicates', 1));
        $pair = $this->get('/patients/duplicates')->assertOk()->inertiaProps('pairs.0');
        $this->assertSame('Same name and date of birth', $pair['because']);

        $this->post('/patients/duplicates/dismiss', ['keep' => $pair['charts'][0]['ulid'], 'duplicate' => $pair['charts'][1]['ulid']])->assertSessionHas('success');
        $this->get('/patients/duplicates')->assertInertia(fn (Assert $page) => $page->has('pairs', 0));
    }

    public function test_a_merge_moves_what_is_in_use_and_leaves_the_history_linked(): void
    {
        $keep = $this->chart('Jordan', '+18015550142');
        $duplicate = $this->chart('Jordon', '+18015550142');   // same number: shown once after the merge
        $duplicate->phones()->create(['organization_id' => $this->clinic->id, 'phone_type' => 'mobile', 'number' => '+18015550188', 'is_primary' => false, 'can_receive_sms' => true]);
        $visit = Appointment::factory()->create(['organization_id' => $this->clinic->id, 'patient_id' => $duplicate->id, 'status' => AppointmentStatus::Requested, 'starts_at' => now()->addDays(3), 'ends_at' => now()->addDays(3)->addHour()]);
        app(VisitRequestTask::class)->open($visit, Actor::Agent, now()->addDay());   // a row that must name the visit's patient
        app(MessageAboutAppointment::class)->handle($visit, MessageKind::Booked);   // a message (history) and a link (in use)

        $this->post('/patients/duplicates/merge', ['keep' => $keep->ulid, 'duplicate' => $duplicate->ulid])->assertSessionHas('success', "Jordon Lee ({$duplicate->mrn}) merged into {$keep->mrn}.");

        $this->assertSame($keep->id, $visit->fresh()->patient_id);
        $this->assertSame($keep->id, Task::sole()->patient_id);
        $this->assertSame($keep->id, PatientAccessToken::sole()->patient_id);
        $this->assertSame(['+18015550142', '+18015550188'], $keep->phones()->orderBy('id')->get()->pluck('number')->all());
        $this->assertSame(1, $keep->phones()->where('is_primary', true)->count());

        $merged = Patient::withTrashed()->find($duplicate->id);
        $this->assertTrue($merged->trashed());   // hidden from lists
        $this->assertSame($keep->id, $merged->merged_into_patient_id);
        $this->assertSame($duplicate->id, PatientMessage::sole()->patient_id);   // the history stays where it was written

        $this->post('/patients/duplicates/merge', ['keep' => $keep->ulid, 'duplicate' => $duplicate->ulid])->assertSessionHasErrors('duplicate');   // gone from the lists
    }
}
