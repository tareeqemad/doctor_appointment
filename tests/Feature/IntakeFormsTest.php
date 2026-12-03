<?php

namespace Tests\Feature;

use App\Actions\Settings\InstallDefaultConstants;
use App\Enums\AuditAction;
use App\Enums\BlockType;
use App\Enums\PatientFormStatus;
use App\Enums\Signer;
use App\Enums\TypeAudience;
use App\Models\Appointment;
use App\Models\AppointmentType;
use App\Models\AuditLog;
use App\Models\FormTemplate;
use App\Models\Location;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientAccessToken;
use App\Models\PatientForm;
use App\Models\PatientGroup;
use App\Models\Provider;
use App\Models\ScheduleTemplate;
use App\Services\SmsService;
use App\Support\Forms\FormFields;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class IntakeFormsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $clinic;

    private Location $location;

    private Provider $provider;

    private Patient $alex;

    private Collection $sent;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2027-03-01 14:00', 'UTC')); // Monday, 9:00 AM in New York
        $this->clinic = Organization::factory()->create(['name' => 'Calm Mind']);
        (new InstallDefaultConstants)->handle($this->clinic);
        $this->signInToClinic($this->clinic);

        $this->location = Location::factory()->for($this->clinic)->create(['timezone' => 'America/New_York']);
        $this->provider = Provider::factory()->for($this->clinic)->create();
        $this->provider->locations()->attach($this->location->id, ['organization_id' => $this->clinic->id]);
        foreach ([['THERAPY', TypeAudience::Individual], ['CPL', TypeAudience::Couple]] as [$code, $audience]) {
            AppointmentType::factory()->for($this->clinic)->forPeople($audience)->create(['code' => $code, 'default_duration_minutes' => 60])
                ->providers()->attach($this->provider->id, ['organization_id' => $this->clinic->id]);
        }
        $week = ScheduleTemplate::factory()->create(['organization_id' => $this->clinic->id, 'provider_id' => $this->provider->id, 'location_id' => $this->location->id, 'starts_on' => '2027-02-28']);
        foreach (range(1, 5) as $day) {
            $week->blocks()->create(['organization_id' => $this->clinic->id, 'day_of_week' => $day, 'start_time' => '08:00', 'end_time' => '12:00', 'block_type' => BlockType::Open]);
        }

        $this->alex = Patient::factory()->for($this->clinic)->create(['first_name' => 'Alex', 'last_name' => 'Rivera', 'date_of_birth' => '1990-04-12', 'status' => 'active']);
        $this->alex->phones->each->update(['number' => '+12125550101', 'can_receive_sms' => true]);

        $this->sent = collect();
        $this->mock(SmsService::class)->shouldReceive('send')->andReturnUsing(function (int $organizationId, string $to, string $body) {
            $this->sent->push(['to' => $to, 'body' => $body]);

            return 'sms-'.$this->sent->count();
        });
    }

    /** A form as Settings → Forms sends it. */
    private function formPayload(array $overrides = []): array
    {
        return [
            'name' => 'Client intake',
            'is_for_new_patients' => true,
            'needs_signature' => true,
            'is_active' => true,
            'fields' => [
                ['key' => 'readfirst', 'type' => 'text', 'label' => 'Please read our policy.', 'required' => true],
                ['key' => 'whynow01', 'type' => 'long', 'label' => 'What brings you here?', 'required' => true],
                ['key' => 'feelings', 'type' => 'choices', 'label' => 'What have you noticed?', 'required' => false, 'options' => ['Low mood', 'Worry']],
                ['key' => 'before01', 'type' => 'yes_no', 'label' => 'Therapy before?', 'required' => true],
            ],
            ...$overrides,
        ];
    }

    private function intake(): FormTemplate
    {
        $this->post('/settings/forms', $this->formPayload())->assertSessionHasNoErrors();

        return FormTemplate::firstWhere('name', 'Client intake');
    }

    /** The forms link in the last text to this number. */
    private function linkTo(string $phone): string
    {
        return '/f/'.Str::match('#/f/([A-Za-z0-9]{40})#', $this->sent->last(fn (array $text) => $text['to'] === $phone)['body']);
    }

    public function test_a_form_is_written_once_and_a_change_after_it_was_sent_is_its_next_version(): void
    {
        $this->post('/settings/forms', $this->formPayload(['fields' => [['key' => 'onlyone1', 'type' => 'choice', 'label' => 'Pick', 'options' => ['Just one']]]]))
            ->assertSessionHasErrors('fields.0.options');
        $intake = $this->intake();
        $this->assertFalse(collect($intake->latestVersion->fields)->firstWhere('type', 'text')['required']);   // text to read is never required

        // not sent yet: a change edits it
        $this->put("/settings/forms/{$intake->ulid}", $this->formPayload(['name' => 'Client intake', 'needs_signature' => false]))->assertSessionHasNoErrors();
        $this->assertSame(1, $intake->versions()->count());

        // sent: a change is the next version, and what was sent keeps its questions
        $this->post("/patients/{$this->alex->ulid}/forms", ['forms' => [$intake->ulid]])->assertSessionHas('success');
        $sent = PatientForm::sole();
        $this->put("/settings/forms/{$intake->ulid}", $this->formPayload(['fields' => [['key' => 'newquest', 'type' => 'short', 'label' => 'Your goal', 'required' => true]]]))->assertSessionHasNoErrors();
        $this->assertSame(2, $intake->fresh()->latestVersion->version);
        $this->assertSame('What brings you here?', $sent->fresh()->version->fields[1]['label']);
    }

    public function test_a_person_opens_their_link_with_their_birth_date_and_signs_a_sealed_form(): void
    {
        $intake = $this->intake();
        $this->post("/patients/{$this->alex->ulid}/forms", ['forms' => [$intake->ulid]])->assertSessionHas('success', 'One form waits for Alex: sent them the link.');
        $this->assertStringNotContainsString('intake', Str::lower($this->sent->last()['body']));   // the text names no form, only the clinic
        $link = $this->linkTo('+12125550101');
        $form = PatientForm::sole();

        // locked until they say who they are; the form itself too
        $this->get($link)->assertInertia(fn (Assert $page) => $page->component('forms/Unlock')->missing('forms'));
        $this->get("{$link}/{$form->ulid}")->assertForbidden();
        $this->post("{$link}/unlock", ['date_of_birth' => '1990-04-13'])->assertSessionHasErrors('date_of_birth');
        $this->post("{$link}/unlock", ['date_of_birth' => '1990-04-12'])->assertSessionHasNoErrors();
        $this->get($link)->assertInertia(fn (Assert $page) => $page->component('forms/Show')->where('forms.0.name', 'Client intake')->where('forms.0.is_open', true));

        // saved on the way, then sent: the required answers and the signature first
        $this->post("{$link}/{$form->ulid}/save", ['answers' => ['whynow01' => 'Stress at work', 'unknown' => 'x']])->assertSessionHasNoErrors();
        $this->assertSame(PatientFormStatus::Started, $form->fresh()->status);
        $this->assertSame(['whynow01' => 'Stress at work'], $form->fresh()->answers);   // only its own questions
        $this->post("{$link}/{$form->ulid}/submit", ['answers' => ['whynow01' => 'Stress at work', 'feelings' => ['Not offered']]])
            ->assertSessionHasErrors(['answers.before01', 'answers.feelings.0', 'signed_name', 'signature', 'agree']);
        $this->post("{$link}/{$form->ulid}/submit", [
            'answers' => ['whynow01' => 'Stress at work', 'feelings' => ['Worry'], 'before01' => 'no'],
            'signed_name' => 'Alex Rivera', 'signature' => 'M 10 10 L 50 60 L 90 20', 'agree' => true,
        ], ['REMOTE_ADDR' => '203.0.113.9'])->assertRedirect($link)->assertSessionHas('success', 'Thank you! Client intake is done.');

        $done = $form->fresh();
        $this->assertSame(PatientFormStatus::Completed, $done->status);
        $this->assertSame('Alex Rivera', $done->signed_name);
        $this->assertSame('203.0.113.9', $done->completed_from_ip);
        $this->assertSame($done->content_hash, FormFields::seal($done));
        $this->post("{$link}/{$form->ulid}/submit", ['answers' => []])->assertNotFound();   // sealed: never sent twice

        // the clinic reads it (whoever reads notes), and the reading is audited
        $this->get("/patients/{$this->alex->ulid}")->assertInertia(fn (Assert $page) => $page->where('forms.0.status.value', 'completed')->where('canReadForms', true));
        $this->get("/patients/{$this->alex->ulid}/forms/{$done->ulid}")->assertInertia(fn (Assert $page) => $page
            ->component('patients/Form')
            ->where('form.fields.2.answer', 'Worry')
            ->where('form.fields.3.answer', 'No')
            ->where('form.signed.name', 'Alex Rivera')
            ->where('form.is_intact', true));
        $this->assertTrue(AuditLog::where('action', AuditAction::View)->where('subject_type', 'patient_form')->exists());

        $this->signInToClinic($this->clinic, 'front_desk');
        $this->get("/patients/{$this->alex->ulid}/forms/{$done->ulid}")->assertForbidden();
    }

    public function test_a_childs_forms_go_to_their_guardian_who_signs_for_them(): void
    {
        $maya = Patient::factory()->for($this->clinic)->create(['first_name' => 'Maya', 'date_of_birth' => '2017-05-02']);
        $maya->phones()->sole()->update(['number' => '+12125550199', 'can_receive_sms' => true]);
        $maya->contacts()->create(['organization_id' => $this->clinic->id, 'is_guardian' => true, 'full_name' => 'Ana Lopez', 'relationship' => 'parent', 'phone' => '+12125550160', 'texts_agreed_at' => now()]);

        $this->post("/patients/{$maya->ulid}/forms", ['forms' => [$this->intake()->ulid]])->assertSessionHas('success');

        $this->assertSame(['+12125550160'], $this->sent->pluck('to')->unique()->values()->all());   // a child: through their guardian only
        $this->assertStringContainsString('For Maya: You have forms to fill in', $this->sent->last()['body']);
        $link = $this->linkTo('+12125550160');
        $form = PatientForm::sole();
        $this->post("{$link}/unlock", ['date_of_birth' => '2017-05-02'])->assertSessionHasNoErrors();   // Maya's birth date, as her guardian knows it
        $this->get("{$link}/{$form->ulid}")->assertInertia(fn (Assert $page) => $page->where('minor.name', 'Maya'));

        $answers = ['whynow01' => 'School', 'feelings' => ['Worry'], 'before01' => 'no'];
        $signed = ['signed_name' => 'Ana Lopez', 'signature' => 'M 10 10 L 50 60', 'agree' => true];
        $this->post("{$link}/{$form->ulid}/submit", ['answers' => $answers, ...$signed])->assertSessionHasErrors(['signed_as' => 'Say who is signing.']);
        $this->post("{$link}/{$form->ulid}/submit", ['answers' => $answers, ...$signed, 'signed_as' => 'guardian'])->assertSessionHasNoErrors();

        $done = $form->fresh();
        $this->assertSame(Signer::Guardian, $done->signed_as);
        $this->get("/patients/{$maya->ulid}/forms/{$done->ulid}")->assertInertia(fn (Assert $page) => $page->where('form.signed.as', 'Their guardian')->where('form.is_intact', true));
    }

    public function test_a_link_that_guesses_birth_dates_stops_working(): void
    {
        $intake = $this->intake();
        $this->post("/patients/{$this->alex->ulid}/forms", ['forms' => [$intake->ulid]]);
        $link = $this->linkTo('+12125550101');

        foreach (range(1, 5) as $try) {
            $this->post("{$link}/unlock", ['date_of_birth' => "1990-01-0{$try}"])->assertSessionHasErrors('date_of_birth');
        }
        $this->assertNotNull(PatientAccessToken::sole()->revoked_at);
        $this->get($link)->assertNotFound();
    }

    public function test_each_new_person_of_a_confirmed_first_session_gets_the_forms_for_new_clients_once(): void
    {
        $intake = $this->intake();
        $sam = Patient::factory()->for($this->clinic)->create(['first_name' => 'Sam', 'status' => 'active']);
        $sam->phones->each->update(['number' => '+12125550102', 'can_receive_sms' => true]);
        $couple = DB::transaction(fn () => PatientGroup::factory()->of($this->alex, $sam)->create());
        $book = fn (string $at, ?PatientGroup $group = null) => $this->post('/appointments', [
            'patient' => $this->alex->ulid, 'group' => $group?->ulid, 'type' => $group ? 'CPL' : 'THERAPY', 'provider' => $this->provider->ulid, 'location' => $this->location->ulid,
            'starts_at' => CarbonImmutable::parse($at, 'America/New_York')->toIso8601String(), 'visit_mode' => 'in_person',
        ])->assertSessionHas('success');

        $book('2027-03-02 09:00', $couple);
        $this->assertEqualsCanonicalizing([$this->alex->id, $sam->id], PatientForm::where('form_template_id', $intake->id)->pluck('patient_id')->all());   // each their own
        $this->assertNotNull($this->linkTo('+12125550102'));

        $book('2027-03-03 09:00');   // already sent: not again
        $this->assertSame(2, PatientForm::count());

        // someone the clinic has seen gets none
        $seen = Patient::factory()->for($this->clinic)->create(['status' => 'active']);
        Appointment::factory()->for($this->clinic)->create(['patient_id' => $seen->id, 'status' => 'completed', 'starts_at' => now()->subWeek(), 'ends_at' => now()->subWeek()->addHour(), 'completed_at' => now()->subWeek()->addHour()]);
        $this->post('/appointments', [
            'patient' => $seen->ulid, 'type' => 'THERAPY', 'provider' => $this->provider->ulid, 'location' => $this->location->ulid,
            'starts_at' => CarbonImmutable::parse('2027-03-04 09:00', 'America/New_York')->toIso8601String(), 'visit_mode' => 'in_person',
        ])->assertSessionHas('success');
        $this->assertFalse(PatientForm::where('patient_id', $seen->id)->exists());
    }

    public function test_a_type_without_forms_for_new_clients_sends_none(): void
    {
        $this->intake();
        AppointmentType::firstWhere('code', 'THERAPY')->update(['has_new_patient_forms' => false]);   // a free consultation

        $this->post('/appointments', [
            'patient' => $this->alex->ulid, 'type' => 'THERAPY', 'provider' => $this->provider->ulid, 'location' => $this->location->ulid,
            'starts_at' => CarbonImmutable::parse('2027-03-02 09:00', 'America/New_York')->toIso8601String(), 'visit_mode' => 'in_person',
        ])->assertSessionHas('success');

        $this->assertSame(0, PatientForm::count());
    }

    public function test_a_form_taken_back_leaves_the_link_and_sending_it_again_reuses_the_one_waiting(): void
    {
        $intake = $this->intake();
        $this->post("/patients/{$this->alex->ulid}/forms", ['forms' => [$intake->ulid]]);
        $this->post("/patients/{$this->alex->ulid}/forms", ['forms' => [$intake->ulid]]);
        $form = PatientForm::sole();   // sent twice: one form, two texts

        $this->delete("/patients/{$this->alex->ulid}/forms/{$form->ulid}")->assertSessionHas('success');
        $this->assertSame(PatientFormStatus::Withdrawn, $form->fresh()->status);
        $link = $this->linkTo('+12125550101');
        $this->post("{$link}/unlock", ['date_of_birth' => '1990-04-12']);
        $this->get("{$link}/{$form->ulid}")->assertNotFound();
        $this->post("/patients/{$this->alex->ulid}/forms/resend")->assertStatus(409);   // nothing waits
    }
}
