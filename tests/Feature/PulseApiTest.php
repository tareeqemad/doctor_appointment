<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Enums\BlockType;
use App\Enums\TaskPriority;
use App\Enums\ToolCallStatus;
use App\Models\AgentConversation;
use App\Models\AgentToolCall;
use App\Models\ApiClient;
use App\Models\Appointment;
use App\Models\AppointmentType;
use App\Models\Location;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientMessage;
use App\Models\Provider;
use App\Models\ScheduleTemplate;
use App\Models\Task;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** The API Pulse (the AI receptionist) uses: every rule holds whatever Pulse asks. */
class PulseApiTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'vst_test_token_for_the_calm_mind_clinic_000000000000';

    private Organization $clinic;

    private Location $location;

    private Provider $provider;

    private string $conversation;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2027-03-01 15:00', 'UTC')); // Monday 8:00 AM in Utah

        $this->clinic = Organization::factory()->create(['name' => 'Calm Mind']);
        app(TenantContext::class)->enter($this->clinic->id);
        $this->location = Location::factory()->for($this->clinic)->create(['timezone' => 'America/Denver', 'name' => 'Salt Lake office']);
        $this->provider = Provider::factory()->for($this->clinic)->create(['first_name' => 'Dana', 'last_name' => 'Hart']);
        $this->provider->locations()->attach($this->location->id, ['organization_id' => $this->clinic->id]);
        foreach ([['CONSULT', 'Free consultation', true], ['THERAPY', 'Therapy session', false]] as [$code, $name, $pulse]) {
            $type = AppointmentType::factory()->for($this->clinic)->create(['code' => $code, 'name' => $name, 'default_duration_minutes' => 15, 'allowed_visit_mode' => 'either', 'can_agent_book' => $pulse]);
            $type->providers()->attach($this->provider->id, ['organization_id' => $this->clinic->id]);
        }
        $week = ScheduleTemplate::factory()->create(['organization_id' => $this->clinic->id, 'provider_id' => $this->provider->id, 'location_id' => $this->location->id, 'starts_on' => '2027-02-28']);
        foreach (range(1, 5) as $day) {
            $week->blocks()->create(['organization_id' => $this->clinic->id, 'day_of_week' => $day, 'start_time' => '09:00', 'end_time' => '10:00', 'block_type' => BlockType::Open]);
            $week->blocks()->create(['organization_id' => $this->clinic->id, 'day_of_week' => $day, 'start_time' => '10:00', 'end_time' => '11:00', 'block_type' => BlockType::Open, 'can_agent_book' => false]);
        }
        ApiClient::create(['organization_id' => $this->clinic->id, 'name' => 'Pulse', 'token_hash' => hash('sha256', self::TOKEN), 'scopes' => ['agent']]);
        app(TenantContext::class)->organizationId = null;

        $this->conversation = $this->withToken(self::TOKEN)
            ->postJson('/api/v1/agent/conversations', ['channel' => 'voice', 'caller_phone' => '(801) 555-0142', 'llm_model' => 'test-model'])
            ->assertCreated()
            ->json('conversation');
    }

    private function tool(string $tool, array $arguments = [], ?string $key = null): TestResponse
    {
        return $this->withToken(self::TOKEN)
            ->withHeaders($key ? ['Idempotency-Key' => $key] : [])
            ->postJson("/api/v1/agent/conversations/{$this->conversation}/tools/{$tool}", $arguments);
    }

    private function at(string $local): string
    {
        return CarbonImmutable::parse($local, 'America/Denver')->toIso8601String();
    }

    private function newCaller(array $overrides = []): array
    {
        return [
            'type' => 'CONSULT', 'provider' => $this->provider->ulid, 'location' => $this->location->ulid,
            'starts_at' => $this->at('2027-03-02 09:00'), 'visit_mode' => 'telehealth',
            'new_patient' => ['first_name' => 'Jordan', 'last_name' => 'Lee', 'date_of_birth' => '1990-04-12', 'phone' => '8015550142', 'state' => 'UT', 'sms_consent' => true],
            ...$overrides,
        ];
    }

    public function test_a_token_is_needed_and_only_opens_its_own_clinic(): void
    {
        $this->flushHeaders();
        $this->postJson('/api/v1/agent/conversations', ['channel' => 'voice', 'llm_model' => 'x'])->assertUnauthorized();
        $this->withToken('vst_wrong')->postJson('/api/v1/agent/conversations', ['channel' => 'voice', 'llm_model' => 'x'])->assertUnauthorized();

        $other = Organization::factory()->create();
        ApiClient::create(['organization_id' => $other->id, 'name' => 'Pulse', 'token_hash' => hash('sha256', 'vst_other'), 'scopes' => ['agent']]);
        $this->withToken('vst_other')->postJson("/api/v1/agent/conversations/{$this->conversation}/tools/clinic_info")->assertNotFound();
    }

    public function test_a_new_caller_is_held_a_time_then_booked_and_texted(): void
    {
        $this->tool('find_patient')->assertOk()->assertJsonPath('result.known_number', false);
        $this->tool('find_slots', ['type' => 'consult', 'from_date' => '2027-03-02', 'days' => 1])
            ->assertOk()
            ->assertJsonCount(4, 'result.slots') // 9:00 … 9:45; Pulse may not book 10-11
            ->assertJsonPath('result.slots.0.says', 'Tuesday, March 2 at 9:00 AM');

        $hold = $this->tool('hold_slot', $this->newCaller())->assertOk()->assertJsonPath('result.status', 'pending')->json('result.appointment');
        $this->assertSame(0, PatientMessage::count()); // nothing is texted for a hold

        $this->tool('book', ['hold' => $hold])->assertOk()->assertJsonPath('result.status', 'confirmed');

        $visit = Appointment::sole();
        $this->assertSame(AgentConversation::sole()->id, $visit->agent_conversation_id);
        $this->assertSame(AgentConversation::sole()->patient_id, $visit->patient_id);
        $this->assertStringContainsString("Calm Mind: you're booked for Tue, Mar 2 at 9:00 AM with Dana Hart.", PatientMessage::sole()->body);
        $this->assertSame([ToolCallStatus::Ok], AgentToolCall::pluck('status')->unique()->values()->all());
        $this->assertSame(4, AgentToolCall::count());
    }

    public function test_a_hold_runs_out_and_frees_the_time(): void
    {
        $hold = $this->tool('hold_slot', $this->newCaller())->json('result.appointment');

        $this->travel(6)->minutes();
        $this->tool('book', ['hold' => $hold])->assertStatus(422)->assertJsonPath('error.code', 'hold_expired');

        $this->artisan('appointments:expire-holds')->expectsOutput('Holds expired: 1');
        $this->assertSame(AppointmentStatus::Expired, Appointment::sole()->status);
    }

    public function test_nothing_about_a_patient_before_they_are_verified_and_three_wrong_tries_lock_it(): void
    {
        $patient = Patient::factory()->for($this->clinic)->create(['first_name' => 'Jordan', 'last_name' => 'Lee', 'date_of_birth' => '1990-04-12']);

        $this->tool('list_visits')->assertStatus(422)->assertJsonPath('error.code', 'not_verified');
        $this->tool('verify_identity', ['first_name' => 'Jordan', 'last_name' => 'Lee', 'date_of_birth' => '1991-04-12'])->assertJsonPath('result.verified', false);
        $this->tool('verify_identity', ['first_name' => 'jordan', 'last_name' => 'LEE', 'date_of_birth' => '1990-04-12'])
            ->assertJsonPath('result.verified', true)
            ->assertJsonPath('result.first_name', 'Jordan');
        $this->assertSame($patient->id, AgentConversation::sole()->patient_id);

        $this->conversation = $this->withToken(self::TOKEN)->postJson('/api/v1/agent/conversations', ['channel' => 'sms', 'llm_model' => 'x'])->json('conversation');
        foreach (range(1, 3) as $try) {
            $this->tool('verify_identity', ['first_name' => 'Jo', 'last_name' => 'Lee', 'date_of_birth' => '1990-04-12']);
        }
        $this->tool('verify_identity', ['first_name' => 'Jordan', 'last_name' => 'Lee', 'date_of_birth' => '1990-04-12'])->assertJsonPath('error.code', 'identity_locked');
    }

    public function test_a_verified_caller_moves_and_cancels_only_their_own_visits(): void
    {
        $this->tool('book', $this->newCaller())->assertOk();
        $mine = Appointment::sole();
        $someoneElse = Appointment::factory()->create(['organization_id' => $this->clinic->id, 'provider_id' => $this->provider->id, 'location_id' => $this->location->id, 'starts_at' => CarbonImmutable::parse('2027-03-04 16:00', 'UTC'), 'ends_at' => CarbonImmutable::parse('2027-03-04 16:15', 'UTC')]);

        $this->tool('list_visits')->assertJsonCount(1, 'result.visits')->assertJsonPath('result.visits.0.appointment', $mine->ulid);
        $this->tool('cancel', ['appointment' => $someoneElse->ulid])->assertJsonPath('error.code', 'unknown_appointment');

        $moved = $this->tool('reschedule', ['appointment' => $mine->ulid, 'starts_at' => $this->at('2027-03-03 09:30')])
            ->assertOk()
            ->assertJsonPath('result.says', 'Wednesday, March 3 at 9:30 AM')
            ->json('result.appointment');

        $this->assertSame(AppointmentStatus::Cancelled, $mine->fresh()->status);
        $this->assertSame($mine->id, Appointment::firstWhere('ulid', $moved)->rescheduled_from_appointment_id);

        $this->tool('cancel', ['appointment' => $moved])->assertOk()->assertJsonPath('result.cancelled', true);
    }

    public function test_a_retried_booking_with_the_same_key_books_once(): void
    {
        $first = $this->tool('book', $this->newCaller(), key: 'call-1-book')->assertOk()->json();
        $again = $this->tool('book', $this->newCaller(), key: 'call-1-book')->assertOk()->json();

        $this->assertSame($first, $again);
        $this->assertSame(1, Appointment::count());
        $this->tool('book', $this->newCaller(['starts_at' => $this->at('2027-03-02 09:30')]), key: 'call-1-book')->assertStatus(409);
    }

    public function test_pulse_cannot_book_what_the_clinic_keeps_for_staff(): void
    {
        $this->tool('book', $this->newCaller(['type' => 'THERAPY']))->assertJsonPath('error.code', 'type_not_bookable');
        $this->tool('book', $this->newCaller(['starts_at' => $this->at('2027-03-02 10:00')]))->assertJsonPath('error.code', 'not_available');
        $this->tool('book', $this->newCaller(['new_patient' => [...$this->newCaller()['new_patient'], 'state' => 'TX']]))->assertOk(); // no license on file: no check

        $this->provider->licenses()->create(['organization_id' => $this->clinic->id, 'state' => 'UT']);
        $this->conversation = $this->withToken(self::TOKEN)->postJson('/api/v1/agent/conversations', ['channel' => 'voice', 'llm_model' => 'x'])->json('conversation');
        $this->tool('book', $this->newCaller([
            'starts_at' => $this->at('2027-03-02 09:30'),
            'new_patient' => ['first_name' => 'Sam', 'last_name' => 'Ray', 'date_of_birth' => '1985-01-01', 'phone' => '5125550100', 'state' => 'TX'],
        ]))->assertJsonPath('error.code', 'not_available'); // not licensed in Texas
    }

    public function test_a_crisis_handoff_is_a_stat_task(): void
    {
        $this->tool('handoff', ['reason' => 'red_flag', 'summary' => 'Caller mentioned wanting to hurt themselves; 988 script read.'])
            ->assertOk()
            ->assertJsonPath('result.mode', 'callback');

        $task = Task::sole();
        $this->assertSame(TaskPriority::Stat, $task->priority);
        $this->assertSame(1, AgentConversation::sole()->handoffs()->count());
    }

    public function test_the_conversation_keeps_what_was_said_and_ends(): void
    {
        $this->withToken(self::TOKEN)->postJson("/api/v1/agent/conversations/{$this->conversation}/messages", ['speaker' => 'patient', 'content' => 'Hi, I would like to book a consultation.'])->assertNoContent();
        $this->withToken(self::TOKEN)->postJson("/api/v1/agent/conversations/{$this->conversation}/end", ['outcome' => 'answered', 'summary' => 'Asked about fees.'])->assertOk();

        $conversation = AgentConversation::sole();
        $this->assertSame('Hi, I would like to book a consultation.', $conversation->messages->first()->content);
        $this->assertSame('ended', $conversation->status->value);
        $this->tool('clinic_info')->assertStatus(409);
    }
}
