<?php

namespace Tests\Feature;

use App\Actions\Messages\ReceiveText;
use App\Actions\Messages\TextPatient;
use App\Enums\ConsentSource;
use App\Enums\EscalationAction;
use App\Enums\EscalationRuleType;
use App\Enums\HandoffReason;
use App\Enums\MessageStatus;
use App\Enums\TaskPriority;
use App\Enums\TaskType;
use App\Models\AgentEscalationRule;
use App\Models\AgentHandoff;
use App\Models\ApiClient;
use App\Models\ClinicPhoneNumber;
use App\Models\Location;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientConsent;
use App\Models\PatientMessage;
use App\Models\Task;
use App\Services\Sms\SignedJsonWebhooks;
use App\Services\SmsService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** What the SMS provider posts: patients' texts (STOP / START / HELP, or a message for the inbox) and delivery reports. */
class SmsWebhookTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'test-webhook-secret';

    private const CLINIC_NUMBER = '+18015550100';

    private const PATIENT_NUMBER = '+18015550142';

    private Organization $clinic;

    private Patient $patient;

    /** Texts sent: to whom, what. */
    private \ArrayObject $texts;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2027-03-01 18:00', 'UTC'));
        config(['services.sms.webhook_secret' => self::SECRET]);

        $this->clinic = Organization::factory()->create(['name' => 'Calm Mind']);
        $this->signInToClinic($this->clinic);
        ClinicPhoneNumber::create(['organization_id' => $this->clinic->id, 'number' => self::CLINIC_NUMBER]);
        $this->patient = $this->patientOn(self::PATIENT_NUMBER, 'Jordan');

        $this->texts = new \ArrayObject;
        $this->mock(SmsService::class)->shouldReceive('send')->andReturnUsing(fn (string $to, string $body) => ($this->texts[] = ['to' => $to, 'body' => $body]) ? 'sms-'.count($this->texts) : '');
    }

    private function patientOn(string $number, string $firstName): Patient
    {
        $patient = Patient::factory()->for($this->clinic)->create(['first_name' => $firstName]);
        $patient->phones()->sole()->update(['number' => $number, 'can_receive_sms' => true]);

        return $patient;
    }

    /** A post signed as the provider signs it (SignedJsonWebhooks). */
    private function webhook(string $path, array $payload, string $secret = self::SECRET, ?int $at = null): TestResponse
    {
        $timestamp = (string) ($at ?? now()->getTimestamp());

        return $this->withHeaders([
            'X-Sms-Timestamp' => $timestamp,
            'X-Sms-Signature' => SignedJsonWebhooks::sign($secret, $timestamp, json_encode($payload)),
        ])->postJson("/api/sms/{$path}", $payload);
    }

    private function text(string $body, string $id = 'in-1', string $from = self::PATIENT_NUMBER, string $to = self::CLINIC_NUMBER): TestResponse
    {
        return $this->webhook('inbound', ['id' => $id, 'from' => $from, 'to' => $to, 'body' => $body]);
    }

    public function test_a_post_not_signed_by_the_provider_or_replayed_later_is_refused(): void
    {
        $this->webhook('inbound', ['id' => 'in-1', 'from' => self::PATIENT_NUMBER, 'to' => self::CLINIC_NUMBER, 'body' => 'STOP'], secret: 'guessed')->assertForbidden();
        $this->webhook('inbound', ['id' => 'in-1', 'from' => self::PATIENT_NUMBER, 'to' => self::CLINIC_NUMBER, 'body' => 'STOP'], at: now()->subMinutes(10)->getTimestamp())->assertForbidden();
        $this->text('Hello', to: '+18015559999')->assertNotFound();   // no clinic has that number

        $this->assertSame(0, PatientMessage::count());
        $this->assertTrue($this->patient->phones()->sole()->can_receive_sms);
    }

    public function test_stop_ends_texts_to_the_number_on_every_chart_and_start_brings_them_back(): void
    {
        $sibling = $this->patientOn(self::PATIENT_NUMBER, 'Sam');   // a family phone

        $this->text('Stop.')->assertNoContent();

        $this->assertFalse($this->patient->phones()->sole()->can_receive_sms);
        $this->assertFalse($sibling->phones()->sole()->can_receive_sms);
        $stop = PatientMessage::sole();
        $this->assertNull($stop->patient_id);   // two charts: the text is the number's, not one patient's
        $withdrawals = PatientConsent::where('is_granted', false)->get();
        $this->assertCount(2, $withdrawals);
        $this->assertTrue($withdrawals->every(fn (PatientConsent $consent) => $consent->source === ConsentSource::SmsReply && $consent->evidence_patient_message_id === $stop->id));
        $this->assertSame([['to' => self::PATIENT_NUMBER, 'body' => "Calm Mind: you won't get any more texts from us. Reply START to get them again."]], $this->texts->getArrayCopy());
        $this->assertNull(app(TextPatient::class)->handle($this->patient->fresh(), 'Your visit is tomorrow.'));   // nothing goes out now

        $this->text('start', id: 'in-2')->assertNoContent();

        $this->assertTrue($this->patient->phones()->sole()->can_receive_sms);
        $this->assertSame(ReceiveText::START_DISCLOSURE, PatientConsent::where('is_granted', true)->where('patient_id', $sibling->id)->sole()->disclosure_version);
        $this->assertSame(0, Task::count());   // nothing for a person to do
    }

    public function test_a_provider_that_answers_the_words_itself_sends_the_only_confirmation(): void
    {
        config(['services.sms.provider_answers_keywords' => true]);

        $this->text('STOP')->assertNoContent();

        $this->assertFalse($this->patient->phones()->sole()->can_receive_sms);   // still recorded
        $this->assertCount(0, $this->texts);
    }

    public function test_help_says_who_is_texting_and_how_to_reach_a_person(): void
    {
        $this->text('HELP')->assertNoContent();

        $this->assertSame('Calm Mind: texts about your visits. Call (801) 555-0100 to reach us. Reply STOP to stop. If this is an emergency, call 911, or call or text 988.', $this->texts[0]['body']);
    }

    public function test_a_patients_text_goes_to_the_inbox_once_per_person_and_gets_one_reply(): void
    {
        $this->text('Can I move my Tuesday visit?')->assertNoContent();
        $this->text('Can I move my Tuesday visit?')->assertNoContent();   // the provider retried the same post
        $this->text('Afternoons are best', id: 'in-2')->assertNoContent();

        $task = Task::where('task_type', TaskType::Callback)->sole();
        $this->assertSame($this->patient->id, $task->patient_id);
        $this->assertSame(self::PATIENT_NUMBER, $task->callback_phone);
        $this->assertSame(['Texted: Can I move my Tuesday visit?', 'Texted: Afternoons are best'], $task->comments()->orderBy('id')->pluck('body')->all());
        $this->assertSame(2, PatientMessage::where('status', MessageStatus::Received)->where('patient_id', $this->patient->id)->count());
        $this->assertCount(1, $this->texts);
        $this->assertStringStartsWith('Calm Mind: Thanks, we got your text', $this->texts[0]['body']);

        $this->setClinicSettings($this->clinic, ['text_reply' => null]);   // a clinic that sends no reply
        $task->update(['status' => 'done', 'completed_at' => now()]);
        $this->text('One more thing', id: 'in-3')->assertNoContent();
        $this->assertCount(1, $this->texts);
        $this->assertSame(2, Task::where('task_type', TaskType::Callback)->count());
    }

    public function test_a_text_reported_undelivered_is_failed_and_one_that_had_to_reach_them_becomes_a_call(): void
    {
        $notice = app(TextPatient::class)->handle($this->patient, 'Your visit on Tue is cancelled.', mustReach: true);
        $reminder = app(TextPatient::class)->handle($this->patient, 'Your visit is tomorrow.');

        $this->webhook('status', ['id' => $notice->external_message_id, 'status' => 'sent'])->assertNoContent();
        $this->assertSame(MessageStatus::Sent, $notice->fresh()->status);   // still on its way

        $this->webhook('status', ['id' => $notice->external_message_id, 'status' => 'undelivered', 'reason' => 'unreachable handset'])->assertNoContent();
        $this->webhook('status', ['id' => $notice->external_message_id, 'status' => 'delivered'])->assertNoContent();   // late: the first final word stands
        $this->webhook('status', ['id' => $reminder->external_message_id, 'status' => 'delivered'])->assertNoContent();
        $this->webhook('status', ['id' => 'a-booking-code', 'status' => 'delivered'])->assertNoContent();   // not a patient's text: nothing to record

        $this->assertSame(MessageStatus::Failed, $notice->fresh()->status);
        $this->assertSame(MessageStatus::Delivered, $reminder->fresh()->status);
        $call = Task::where('task_type', TaskType::Callback)->sole();
        $this->assertStringContainsString("the text wasn't delivered: unreachable handset", $call->comments()->sole()->body);
    }

    public function test_a_text_sent_at_night_is_due_in_working_hours(): void
    {
        $location = Location::factory()->for($this->clinic)->create(['timezone' => 'America/Denver']);   // Mon–Fri 9 to 5
        ClinicPhoneNumber::where('number', self::CLINIC_NUMBER)->update(['location_id' => $location->id]);
        $this->travelTo(CarbonImmutable::parse('2027-03-01 23:00', 'America/Denver'));   // Monday night

        $this->text('Can I move my visit?')->assertNoContent();

        $task = Task::where('task_type', TaskType::Callback)->sole();
        $this->assertSame(TaskPriority::High, $task->priority);
        $this->assertTrue($task->due_at->equalTo(CarbonImmutable::parse('2027-03-02 11:00', 'America/Denver')));   // two working hours into Tuesday
    }

    public function test_pulse_reads_each_text_once_and_a_crisis_becomes_urgent_and_alerts_the_clinician(): void
    {
        $token = 'pulse-test-token';
        ApiClient::create(['organization_id' => $this->clinic->id, 'name' => 'Pulse', 'token_hash' => hash('sha256', $token), 'scopes' => ['agent']]);
        $rule = AgentEscalationRule::create([
            'organization_id' => $this->clinic->id, 'name' => 'Suicide or self-harm', 'rule_type' => EscalationRuleType::RedFlag, 'action' => EscalationAction::StopAnd911,
            'match_definition' => ['description' => 'Talks about ending their life', 'examples' => ['I want to die']], 'approved_at' => now(),
        ]);
        $this->setClinicSettings($this->clinic, ['urgent_alert_phone' => '+18015550111']);
        $pulse = fn (string $method, string $uri, array $body = []) => $this->withToken($token)->withHeaders(['Idempotency-Key' => (string) str()->uuid()])->json($method, "/api/v1/agent/{$uri}", $body);

        $this->text('STOP', id: 'in-0');   // a keyword: nothing to read
        $this->text('START', id: 'in-1');
        $this->text("I don't want to be here anymore", id: 'in-2');
        $this->text('Also, is parking free?', id: 'in-3');

        $waiting = $pulse('GET', 'texts')->assertOk()->assertJsonPath('meta.red_flag_rules.0.rule', $rule->ulid)->json('data');
        $this->assertSame(["I don't want to be here anymore", 'Also, is parking free?'], array_column($waiting, 'body'));

        $pulse('POST', "texts/{$waiting[1]['id']}/triage", ['crisis' => false, 'llm_model' => 'test-model'])->assertOk()->assertJson(['crisis' => false]);
        $pulse('POST', "texts/{$waiting[0]['id']}/triage", ['crisis' => true, 'llm_model' => 'test-model'])->assertUnprocessable();   // a crisis names its rule
        $pulse('POST', "texts/{$waiting[0]['id']}/triage", ['crisis' => true, 'rule' => $rule->ulid, 'summary' => 'Says they do not want to be here', 'llm_model' => 'test-model'])
            ->assertOk()->assertJson(['crisis' => true, 'clinician_alerted' => true]);
        $pulse('POST', "texts/{$waiting[0]['id']}/triage", ['crisis' => false, 'llm_model' => 'test-model'])->assertStatus(409);   // read once

        $task = Task::where('task_type', TaskType::Callback)->sole();   // both texts went to one task
        $this->assertSame(TaskPriority::Stat, $task->priority);
        $this->assertSame(HandoffReason::RedFlag, AgentHandoff::where('task_id', $task->id)->sole()->reason_code);
        $this->assertSame('+18015550111', collect($this->texts)->last()['to']);   // the on-call clinician
        $this->assertSame([], $pulse('GET', 'texts')->json('data'));
    }
}
