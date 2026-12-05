<?php

namespace Tests\Feature;

use App\Actions\Forms\SaveFormAnswers;
use App\Actions\Settings\InstallDefaultConstants;
use App\Enums\TaskPriority;
use App\Enums\TaskType;
use App\Models\FormTemplate;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientForm;
use App\Models\PatientMeasureScore;
use App\Models\Provider;
use App\Models\Task;
use App\Models\User;
use App\Services\SmsService;
use App\Support\Database\CorePkg;
use App\Support\Tenancy\RowLevelSecurity;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Standard questionnaires (PHQ-9, GAD-7): sent as forms, worded as published, scored when completed; a safety answer asks for the provider at once. */
class MeasuresTest extends TestCase
{
    use RefreshDatabase;

    private Organization $clinic;

    private User $therapist;

    private Patient $alex;

    private Collection $sent;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2027-03-01 14:00', 'UTC'));
        $this->clinic = Organization::factory()->create(['name' => 'Calm Mind', 'timezone' => 'America/New_York']);
        (new InstallDefaultConstants)->handle($this->clinic);
        $this->setOrganizationSettings($this->clinic, ['urgent_alert_phone' => '+12125550199']);
        $this->therapist = $this->signInToClinic($this->clinic, 'provider');
        $provider = Provider::factory()->for($this->clinic)->create(['user_id' => $this->therapist->id]);

        $this->alex = Patient::factory()->for($this->clinic)->create(['first_name' => 'Alex', 'date_of_birth' => '1990-04-12', 'primary_provider_id' => $provider->id]);
        $this->alex->phones->each->update(['number' => '+12125550101', 'can_receive_sms' => true]);

        $this->sent = collect();
        $this->mock(SmsService::class)->shouldReceive('send')->andReturnUsing(fn (int $organizationId, string $to, string $body) => $this->sent->push(['to' => $to, 'body' => $body]) ? 'sms-'.$this->sent->count() : '');
    }

    private function phq9(): FormTemplate
    {
        return FormTemplate::where('name', 'PHQ-9 (depression)')->sole();
    }

    /** Alex fills in the PHQ-9 from the link texted to him, answering each question with these points (0–3). */
    private function fillPhq9(array $points): TestResponse
    {
        $this->post("/patients/{$this->alex->ulid}/forms", ['forms' => [$this->phq9()->ulid]])->assertSessionHas('success');
        $link = '/f/'.Str::match('#/f/([A-Za-z0-9]{40})#', $this->sent->last()['body']);
        $this->post("{$link}/unlock", ['date_of_birth' => '1990-04-12']);
        $answers = ['Not at all', 'Several days', 'More than half the days', 'Nearly every day'];
        $form = PatientForm::latest('id')->first();
        $this->get("{$link}/{$form->ulid}")->assertInertia(fn (Assert $page) => $page->where('form.is_measure', true));   // where help is, while they answer

        return $this->post("{$link}/{$form->ulid}/submit", ['answers' => collect($points)->mapWithKeys(fn (int $p, int $i) => [sprintf('phq9item%02d', $i + 1) => $answers[$p]])->all()]);
    }

    public function test_each_clinic_has_the_questionnaires_worded_as_published_and_never_edits_them(): void
    {
        $phq9 = $this->phq9();
        $fields = $phq9->latestVersion->fields;
        $this->assertCount(10, $fields);   // the instructions, then 9 questions
        $this->assertSame('Thoughts that you would be better off dead or of hurting yourself in some way', $fields[9]['label']);
        $this->assertSame(['Not at all', 'Several days', 'More than half the days', 'Nearly every day'], $fields[1]['options']);
        $this->assertTrue(FormTemplate::where('name', 'GAD-7 (anxiety)')->exists());

        (new InstallDefaultConstants)->handle($this->clinic);   // a deploy runs it again
        $this->assertSame(1, $phq9->versions()->count());

        $this->signInToClinic($this->clinic);   // an admin, who writes the clinic's forms
        $this->get('/settings/forms')->assertInertia(fn (Assert $page) => $page->where('figures.0.value', 0));   // not the clinic's own forms
        $this->put("/settings/forms/{$phq9->ulid}", ['name' => 'Mine now', 'fields' => [['key' => 'question', 'type' => 'short', 'label' => 'Anything']]])->assertNotFound();
    }

    public function test_a_completed_questionnaire_is_scored_with_the_band_it_fell_in(): void
    {
        $this->fillPhq9([2, 2, 1, 2, 1, 1, 1, 1, 0])->assertSessionHas('success', 'Thank you! PHQ-9 (depression) is done.');

        $score = PatientMeasureScore::sole();
        $this->assertSame([11, 3, 'Moderate', false], [$score->total_score, $score->band_level, $score->band, $score->has_critical_answer]);
        $this->assertSame($this->alex->id, $score->form->patient_id);
        $this->assertSame(0, Task::where('task_type', TaskType::MeasureAlert)->count());
        $this->assertSame(1, $this->sent->count());   // only the link: nobody is alerted
    }

    public function test_a_safety_answer_above_zero_asks_for_their_provider_at_once(): void
    {
        $this->fillPhq9([0, 0, 0, 0, 0, 0, 0, 0, 1]);

        $score = PatientMeasureScore::sole();
        $this->assertSame([1, 'Minimal', true], [$score->total_score, $score->band, $score->has_critical_answer]);

        $task = Task::where('task_type', TaskType::MeasureAlert)->sole();
        $this->assertSame([TaskPriority::Stat, $this->therapist->id, $this->alex->id], [$task->priority, $task->assigned_to_user_id, $task->patient_id]);
        $this->assertStringNotContainsString('Alex', $task->title);

        $alert = $this->sent->last();
        $this->assertSame('+12125550199', $alert['to']);   // the clinic's on-call mobile
        $this->assertStringContainsString('answered a safety question on a PHQ-9', $alert['body']);
        $this->assertStringNotContainsString('Alex', $alert['body']);
    }

    public function test_a_client_on_the_runtime_login_gets_scored_without_reading_any_score(): void
    {
        $this->post("/patients/{$this->alex->ulid}/forms", ['forms' => [$this->phq9()->ulid]])->assertSessionHas('success');
        $form = PatientForm::sole();
        $answers = collect(range(1, 9))->mapWithKeys(fn (int $i) => [sprintf('phq9item%02d', $i) => 'Several days'])->all();

        DB::statement('SET LOCAL ROLE '.RowLevelSecurity::RUNTIME_ROLE);   // as the app, for a client: no staff login
        CorePkg::enterOrganization($this->clinic->id, untilTransactionEnds: true);
        CorePkg::actAs(null, untilTransactionEnds: true);
        app(SaveFormAnswers::class)->handle($form, $answers, true, null, request());
        $seenByTheClient = PatientMeasureScore::count();
        DB::statement('RESET ROLE');

        $this->assertSame(0, $seenByTheClient);   // a clinical record: not theirs to read
        $this->assertSame([9, 'Mild'], [PatientMeasureScore::sole()->total_score, PatientMeasureScore::sole()->band]);
    }
}
