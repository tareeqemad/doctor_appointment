<?php

namespace Tests\Feature;

use App\Actions\Agent\HandOffToClinic;
use App\Enums\AgentTool;
use App\Enums\AppointmentStatus;
use App\Enums\ApprovalPolicy;
use App\Enums\AutoApprovalReason;
use App\Enums\BlockType;
use App\Enums\TaskPriority;
use App\Enums\ToolCallStatus;
use App\Enums\TypeAudience;
use App\Models\AgentConversation;
use App\Models\AgentToolCall;
use App\Models\ApiClient;
use App\Models\ApiIdempotencyKey;
use App\Models\Appointment;
use App\Models\AppointmentType;
use App\Models\Location;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientGroup;
use App\Models\PatientMessage;
use App\Models\Provider;
use App\Models\ScheduleTemplate;
use App\Models\Task;
use App\Providers\AppServiceProvider;
use App\Services\SmsService;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use RuntimeException;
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

        $this->conversation = $this->startConversation(['channel' => 'voice', 'caller_phone' => '(801) 555-0142']);
    }

    private function startConversation(array $details = []): string
    {
        return $this->api('POST', '/api/v1/agent/conversations', ['channel' => 'voice', 'llm_model' => 'test-model', ...$details])->assertCreated()->json('data.id');
    }

    /** A request as Pulse sends it: its token, and a fresh Idempotency-Key unless one is given (false: none). */
    private function api(string $method, string $uri, array $body = [], string|false|null $key = null): TestResponse
    {
        $this->flushHeaders();

        return $this->withToken(self::TOKEN)
            ->withHeaders($key === false ? [] : ['Idempotency-Key' => $key ?? (string) Str::uuid()])
            ->json($method, $uri, $body);
    }

    private function tool(string $tool, array $arguments = [], string|false|null $key = null): TestResponse
    {
        return $this->api('POST', "/api/v1/agent/conversations/{$this->conversation}/tools/{$tool}", $arguments, $key);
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
        $this->postJson('/api/v1/agent/conversations', ['channel' => 'voice', 'llm_model' => 'x'])->assertUnauthorized()->assertJsonPath('error.code', 'unauthenticated');
        $this->withToken('vst_wrong')->postJson('/api/v1/agent/conversations', ['channel' => 'voice', 'llm_model' => 'x'])->assertUnauthorized();

        $other = Organization::factory()->create();
        ApiClient::create(['organization_id' => $other->id, 'name' => 'Pulse', 'token_hash' => hash('sha256', 'vst_other'), 'scopes' => ['agent']]);
        $this->flushHeaders();
        $this->withToken('vst_other')->postJson("/api/v1/agent/conversations/{$this->conversation}/tools/clinic_info")->assertNotFound()->assertJsonPath('error.code', 'not_found');
    }

    public function test_the_tool_list_gives_pulse_the_same_rules_the_api_enforces(): void
    {
        $tools = $this->api('GET', '/api/v1/agent/tools', key: false)->assertOk()->json('data');
        $book = collect($tools)->firstWhere('name', 'book');

        $this->assertCount(count(AgentTool::cases()), $tools);
        $this->assertTrue($book['changes_data']);
        $this->assertFalse(collect($tools)->firstWhere('name', 'find_slots')['changes_data']);
        $this->assertSame(['type', 'provider', 'location', 'starts_at', 'visit_mode'], $book['input_schema']['required']);
        $this->assertSame(['in_person', 'telehealth'], $book['input_schema']['properties']['visit_mode']['enum']);
        $this->assertSame(['first_name', 'last_name', 'date_of_birth', 'phone'], $book['input_schema']['properties']['new_patient']['required']);

        $this->tool('book', ['type' => 'CONSULT', 'visit_mode' => 'by_pigeon'])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'invalid_arguments')
            ->assertJsonStructure(['error' => ['message', 'details' => ['provider', 'location', 'starts_at', 'visit_mode'], 'request_id']]);
        $this->assertSame(ToolCallStatus::Denied, AgentToolCall::sole()->status);
    }

    public function test_a_new_caller_is_held_a_time_then_booked_and_texted(): void
    {
        $this->tool('find_patient')->assertOk()->assertJsonPath('data.known_number', false);
        $this->tool('find_slots', ['type' => 'consult', 'from_date' => '2027-03-02', 'days' => 1])
            ->assertOk()
            ->assertJsonCount(4, 'data.slots') // 9:00 … 9:45; Pulse may not book 10-11
            ->assertJsonPath('data.slots.0.says', 'Tuesday, March 2 at 9:00 AM');

        $hold = $this->tool('hold_slot', $this->newCaller())->assertOk()->assertJsonPath('data.status', 'pending')->json('data.appointment');
        $this->assertSame(0, PatientMessage::count()); // nothing is texted for a hold

        $this->tool('confirm_hold', ['appointment' => $hold])->assertOk()->assertJsonPath('data.status', 'confirmed')->assertJsonPath('data.hold_expires_at', null);

        $visit = Appointment::sole();
        $this->assertSame(AgentConversation::sole()->id, $visit->agent_conversation_id);
        $this->assertSame(AgentConversation::sole()->patient_id, $visit->patient_id);
        $this->assertStringContainsString('Calm Mind: You have your first appointment Tue, Mar 2 at 9:00 AM.', PatientMessage::sole()->body);
        $this->assertSame([ToolCallStatus::Ok], AgentToolCall::pluck('status')->unique()->values()->all());
        $this->assertSame(4, AgentToolCall::count());
    }

    public function test_a_hold_runs_out_and_frees_the_time(): void
    {
        $hold = $this->tool('hold_slot', $this->newCaller())->json('data.appointment');

        $this->travel(6)->minutes();
        $this->tool('confirm_hold', ['appointment' => $hold])->assertStatus(422)->assertJsonPath('error.code', 'hold_expired');

        $this->artisan('appointments:expire-holds')->assertSuccessful();
        $this->assertSame(AppointmentStatus::Expired, Appointment::sole()->status);
    }

    public function test_nothing_about_a_patient_before_they_are_verified_and_three_wrong_tries_lock_it(): void
    {
        $patient = Patient::factory()->for($this->clinic)->create(['first_name' => 'Jordan', 'last_name' => 'Lee', 'date_of_birth' => '1990-04-12']);

        $this->tool('list_visits')->assertStatus(422)->assertJsonPath('error.code', 'not_verified');
        $this->tool('verify_identity', ['first_name' => 'Jordan', 'last_name' => 'Lee', 'date_of_birth' => '1991-04-12'])->assertJsonPath('data.verified', false);
        $this->tool('verify_identity', ['first_name' => 'jordan', 'last_name' => 'LEE', 'date_of_birth' => '1990-04-12'])
            ->assertJsonPath('data.verified', true)
            ->assertJsonPath('data.first_name', 'Jordan');
        $this->assertSame($patient->id, AgentConversation::sole()->patient_id);
        $this->assertSame('jordan LEE', AgentConversation::sole()->caller_name);   // as they said it

        $this->conversation = $this->startConversation(['channel' => 'sms']);
        foreach (range(1, 3) as $try) {
            $this->tool('verify_identity', ['first_name' => 'Jo', 'last_name' => 'Lee', 'date_of_birth' => '1990-04-12']);
        }
        $this->tool('verify_identity', ['first_name' => 'Jordan', 'last_name' => 'Lee', 'date_of_birth' => '1990-04-12'])->assertJsonPath('error.code', 'identity_locked');
    }

    /** A patient on file with a phone that takes texts, and a visit next week. */
    private function patientOnFile(string $phone = '+18015550199', bool $withVisit = true): Patient
    {
        $patient = Patient::factory()->for($this->clinic)->create(['first_name' => 'Jordan', 'last_name' => 'Lee', 'preferred_name' => null, 'date_of_birth' => '1990-04-12', 'status' => 'active']);
        $patient->phones->each->update(['number' => $phone, 'can_receive_sms' => true]);
        $withVisit && Appointment::factory()->create(['organization_id' => $this->clinic->id, 'patient_id' => $patient->id, 'provider_id' => $this->provider->id, 'location_id' => $this->location->id, 'status' => AppointmentStatus::Confirmed, 'starts_at' => CarbonImmutable::parse('2027-03-04 16:00', 'UTC'), 'ends_at' => CarbonImmutable::parse('2027-03-04 16:15', 'UTC')]);

        return $patient;
    }

    private function verifyJordan(): TestResponse
    {
        return $this->tool('verify_identity', ['first_name' => 'Jordan', 'last_name' => 'Lee', 'date_of_birth' => '1990-04-12']);
    }

    /** Captures the texts that would go out, so a test can read the code. */
    private function captureTexts(): \ArrayObject
    {
        $sent = new \ArrayObject;
        $this->mock(SmsService::class)->shouldReceive('send')->andReturnUsing(function (int $organizationId, string $to, string $body) use ($sent) {
            $sent[] = ['to' => $to, 'body' => $body];

            return 'sms-'.count($sent);
        });

        return $sent;
    }

    public function test_a_caller_on_a_number_not_on_the_chart_must_prove_they_hold_the_charts_phone(): void
    {
        $this->patientOnFile();   // the call comes from 801-555-0142, the chart has 801-555-0199
        $texts = $this->captureTexts();

        $this->verifyJordan()->assertJsonPath('data.verified', true)->assertJsonPath('data.code_required', true)->assertJsonPath('data.can_text_code', true);
        $this->tool('list_visits')->assertStatus(422)->assertJsonPath('error.code', 'code_required');
        $this->tool('check_code', ['code' => '123456'])->assertJsonPath('error.code', 'no_code');

        $this->tool('send_code')->assertJsonPath('data.phone', 'ending in 0199');
        $this->assertSame('+18015550199', $texts[0]['to']);   // the chart's phone, never the caller's
        preg_match('/code is (\d{6})/', $texts[0]['body'], $code);
        $this->assertStringNotContainsString($code[1], PatientMessage::sole()->body);   // the file keeps the text without the code

        $wrong = $code[1] === '000000' ? '111111' : '000000';
        $this->tool('check_code', ['code' => $wrong])->assertJsonPath('data.confirmed', false);
        $this->tool('list_visits')->assertJsonPath('error.code', 'code_required');
        $this->tool('check_code', ['code' => " {$code[1]} "])->assertJsonPath('data.confirmed', true);
        $this->tool('list_visits')->assertOk()->assertJsonCount(1, 'data.visits');
    }

    public function test_a_caller_on_the_charts_phone_with_a_confirmed_caller_id_needs_no_code(): void
    {
        $this->patientOnFile('+18015550142');
        $this->conversation = $this->startConversation(['caller_phone' => '801-555-0142', 'caller_attestation' => 'A']);

        $this->verifyJordan()->assertJsonPath('data.code_required', false)->assertJsonPath('data.can_text_code', null);
        $this->tool('list_visits')->assertOk()->assertJsonCount(1, 'data.visits');
    }

    public function test_the_clinic_decides_how_sure_to_be(): void
    {
        $this->patientOnFile();
        $this->setOrganizationSettings($this->clinic, ['identity_check' => 'name_and_dob']);
        $this->verifyJordan()->assertJsonPath('data.code_required', false);
        $this->tool('list_visits')->assertOk();

        $this->patientOnFile('+18015550142', withVisit: false)->update(['first_name' => 'Avery']);
        $this->setOrganizationSettings($this->clinic, ['identity_check' => 'code_always']);
        $this->conversation = $this->startConversation(['caller_phone' => '801-555-0142', 'caller_attestation' => 'A']);
        $this->tool('verify_identity', ['first_name' => 'Avery', 'last_name' => 'Lee', 'date_of_birth' => '1990-04-12'])->assertJsonPath('data.code_required', true);   // even a clean call
    }

    public function test_one_number_answering_as_several_patients_is_asked_for_a_code(): void
    {
        $this->setOrganizationSettings($this->clinic, ['identity_check' => 'code_when_risky']);
        $this->patientOnFile('+18015550142');
        $sibling = $this->patientOnFile('+18015550142', withVisit: false);
        $sibling->update(['first_name' => 'Casey']);
        $this->conversation = $this->startConversation(['caller_phone' => '801-555-0142', 'caller_attestation' => 'A']);
        $this->verifyJordan()->assertJsonPath('data.code_required', false);

        $this->conversation = $this->startConversation(['caller_phone' => '801-555-0142', 'caller_attestation' => 'A']);
        $this->tool('verify_identity', ['first_name' => 'Casey', 'last_name' => 'Lee', 'date_of_birth' => '1990-04-12'])->assertJsonPath('data.code_required', true);
        $this->assertSame(['number_used_for_others'], AgentConversation::latest('id')->first()->identityVerifications()->where('is_successful', true)->sole()->risk_signals->map->value->all());
    }

    public function test_details_that_match_an_existing_chart_book_for_it_but_unlock_nothing(): void
    {
        $this->patientOnFile('+18015550142');   // the caller knows Jordan's name, birth date and phone

        $this->tool('book', $this->newCaller())->assertOk();
        $this->assertSame(2, Appointment::where('patient_id', Patient::sole()->id)->count());   // no second chart
        $this->tool('list_visits')->assertJsonPath('error.code', 'not_verified');
        $this->assertNull(AgentConversation::sole()->patient_id);
    }

    public function test_codes_have_few_tries_few_sends_and_a_short_life(): void
    {
        $this->patientOnFile();
        $this->captureTexts();
        $this->verifyJordan();

        $this->tool('send_code')->assertOk();
        foreach (range(1, 3) as $try) {
            $this->tool('check_code', ['code' => '99999999']);
        }
        $this->tool('check_code', ['code' => '99999999'])->assertJsonPath('error.code', 'code_locked');

        $this->tool('send_code')->assertOk();
        $this->travel(11)->minutes();
        $this->tool('check_code', ['code' => '123456'])->assertJsonPath('error.code', 'no_code');   // expired
        $this->tool('send_code')->assertOk();
        $this->tool('send_code')->assertJsonPath('error.code', 'too_many_codes');   // 3 an hour
    }

    public function test_a_partner_hears_the_session_together_but_only_its_main_contact_changes_it(): void
    {
        $this->setOrganizationSettings($this->clinic, ['identity_check' => 'name_and_dob']);   // name and birth date are enough here
        $jordan = $this->patientOnFile(withVisit: false);
        $partner = Patient::factory()->for($this->clinic)->create(['status' => 'active']);
        $couple = DB::transaction(fn () => PatientGroup::factory()->of($partner, $jordan)->create());   // the partner is the main contact
        $together = Appointment::factory()->create(['organization_id' => $this->clinic->id, 'patient_id' => $partner->id, 'patient_group_id' => $couple->id, 'provider_id' => $this->provider->id, 'location_id' => $this->location->id, 'status' => AppointmentStatus::Confirmed, 'starts_at' => CarbonImmutable::parse('2027-03-04 16:00', 'UTC'), 'ends_at' => CarbonImmutable::parse('2027-03-04 17:00', 'UTC')]);
        $this->verifyJordan();

        $this->tool('list_visits')->assertJsonPath('data.visits.0.appointment', $together->ulid);
        $this->tool('cancel', ['appointment' => $together->ulid])->assertJsonPath('error.code', 'not_the_contact');
        $this->assertSame(AppointmentStatus::Confirmed, $together->fresh()->status);
    }

    public function test_the_main_contact_books_a_session_together_and_each_of_them_gets_their_own_text(): void
    {
        $this->setOrganizationSettings($this->clinic, ['identity_check' => 'name_and_dob']);
        $sent = $this->captureTexts();
        $jordan = $this->patientOnFile(withVisit: false);
        $sam = Patient::factory()->for($this->clinic)->create(['first_name' => 'Sam', 'status' => 'active']);
        $sam->phones->each->update(['number' => '+18015550177', 'can_receive_sms' => true]);
        $couple = DB::transaction(fn () => PatientGroup::factory()->of($jordan, $sam)->create());   // Jordan is the main contact
        AppointmentType::factory()->for($this->clinic)->forPeople(TypeAudience::Couple)->create(['code' => 'COUPLES', 'default_duration_minutes' => 15, 'allowed_visit_mode' => 'either'])
            ->providers()->attach($this->provider->id, ['organization_id' => $this->clinic->id]);
        $this->verifyJordan();

        $this->tool('clinic_info')->assertJsonPath('data.visit_types.0.code', 'COUPLES')->assertJsonPath('data.visit_types.0.for', 'couple')->assertJsonPath('data.visit_types.1.for', 'individual');
        $this->tool('book', [...Arr::except($this->newCaller(), 'new_patient'), 'type' => 'COUPLES'])->assertOk();

        $session = Appointment::sole();
        $this->assertSame($couple->id, $session->patient_group_id);
        $this->assertEqualsCanonicalizing([$jordan->id, $sam->id], $session->attendees()->pluck('patient_id')->all());
        $texts = collect($sent)->keyBy('to');
        $this->assertStringContainsString('Details or changes: ', $texts['+18015550199']['body']);   // the main contact
        $this->assertStringContainsString('You have an appointment Tue, Mar 2 at 9:00 AM. Confirm: ', $texts['+18015550177']['body']);   // the partner confirms only
    }

    public function test_a_session_together_is_booked_only_by_its_main_contact_and_only_for_people_seen_together(): void
    {
        $this->setOrganizationSettings($this->clinic, ['identity_check' => 'name_and_dob']);
        AppointmentType::factory()->for($this->clinic)->forPeople(TypeAudience::Couple)->create(['code' => 'COUPLES', 'default_duration_minutes' => 15, 'allowed_visit_mode' => 'either'])
            ->providers()->attach($this->provider->id, ['organization_id' => $this->clinic->id]);
        $together = [...Arr::except($this->newCaller(), 'new_patient'), 'type' => 'COUPLES'];

        $this->tool('book', [...$together, 'new_patient' => $this->newCaller()['new_patient']])->assertJsonPath('error.code', 'not_seen_together');
        $this->assertSame(0, Patient::count());   // nothing half-done: no chart made for it

        $jordan = $this->patientOnFile(withVisit: false);
        $this->verifyJordan();
        $this->tool('book', $together)->assertJsonPath('error.code', 'not_seen_together');

        DB::transaction(fn () => PatientGroup::factory()->of(Patient::factory()->for($this->clinic)->create(), $jordan)->create());   // the partner is the main contact
        $this->tool('book', $together)->assertJsonPath('error.code', 'not_the_contact');
        $this->assertSame(0, Appointment::count());
    }

    public function test_a_verified_caller_moves_and_cancels_only_their_own_visits(): void
    {
        $this->tool('book', $this->newCaller())->assertOk();
        $mine = Appointment::sole();
        $someoneElse = Appointment::factory()->create(['organization_id' => $this->clinic->id, 'provider_id' => $this->provider->id, 'location_id' => $this->location->id, 'starts_at' => CarbonImmutable::parse('2027-03-04 16:00', 'UTC'), 'ends_at' => CarbonImmutable::parse('2027-03-04 16:15', 'UTC')]);

        $this->tool('list_visits')->assertJsonCount(1, 'data.visits')->assertJsonPath('data.visits.0.appointment', $mine->ulid);
        $this->tool('cancel', ['appointment' => $someoneElse->ulid])->assertJsonPath('error.code', 'unknown_appointment');
        $this->tool('reschedule', ['appointment' => $mine->ulid, 'starts_at' => $this->at('2027-03-03 09:30'), 'provider' => (string) Str::ulid()])->assertJsonPath('error.code', 'unknown_provider');
        $this->tool('reschedule', ['appointment' => $mine->ulid, 'starts_at' => $this->at('2027-03-03 10:30')])->assertJsonPath('error.code', 'not_available');
        $this->assertSame(AppointmentStatus::Confirmed, $mine->fresh()->status);   // a refused move leaves the visit as it was

        $moved = $this->tool('reschedule', ['appointment' => $mine->ulid, 'starts_at' => $this->at('2027-03-03 09:30')])
            ->assertOk()
            ->assertJsonPath('data.says', 'Wednesday, March 3 at 9:30 AM')
            ->json('data.appointment');

        $this->assertSame(AppointmentStatus::Cancelled, $mine->fresh()->status);
        $this->assertSame($mine->id, Appointment::firstWhere('ulid', $moved)->rescheduled_from_appointment_id);

        $this->tool('cancel', ['appointment' => $moved])->assertOk()->assertJsonPath('data.cancelled', true);
    }

    public function test_a_move_never_leaves_the_patient_without_a_visit(): void
    {
        AppointmentType::withoutGlobalScopes()->where('code', 'CONSULT')->update(['approval_policy' => ApprovalPolicy::Always]);
        $this->tool('book', $this->newCaller())->assertOk()->assertJsonPath('data.status', 'requested');
        $first = Appointment::sole();
        $this->signInToClinic($this->clinic);
        $this->post('/inbox/requests/approve', ['appointments' => [$first->ulid]])->assertSessionHas('success');   // the clinic approved Jordan's consultation
        app(TenantContext::class)->organizationId = null;

        // a new time with the same provider keeps that approval
        $sameProvider = $this->tool('reschedule', ['appointment' => $first->ulid, 'starts_at' => $this->at('2027-03-02 09:15')])->assertOk()->assertJsonPath('data.status', 'confirmed')->json('data.appointment');
        $this->assertSame(AppointmentStatus::Cancelled, $first->fresh()->status);

        // another provider is decided afresh: a request, and the confirmed visit stays until it's answered
        $sam = Provider::factory()->for($this->clinic)->create(['first_name' => 'Sam', 'last_name' => 'Ruiz']);
        app(TenantContext::class)->enter($this->clinic->id);
        $sam->locations()->attach($this->location->id, ['organization_id' => $this->clinic->id]);
        AppointmentType::firstWhere('code', 'CONSULT')->providers()->attach($sam->id, ['organization_id' => $this->clinic->id]);
        $week = ScheduleTemplate::factory()->create(['organization_id' => $this->clinic->id, 'provider_id' => $sam->id, 'location_id' => $this->location->id, 'starts_on' => '2027-02-28']);
        $week->blocks()->create(['organization_id' => $this->clinic->id, 'day_of_week' => 2, 'start_time' => '09:00', 'end_time' => '10:00', 'block_type' => BlockType::Open]);
        app(TenantContext::class)->organizationId = null;

        $move = $this->tool('reschedule', ['appointment' => $sameProvider, 'starts_at' => $this->at('2027-03-02 09:30'), 'provider' => $sam->ulid])->assertOk()->assertJsonPath('data.status', 'requested')->json('data.appointment');
        $this->assertSame(AppointmentStatus::Confirmed, Appointment::firstWhere('ulid', $sameProvider)->status);

        // declined: the first time stands, and the patient is told so
        $this->post("/inbox/requests/{$move}/decline")->assertSessionHas('success', 'Declined. Their first time stands. They get a text saying so.');
        $this->assertSame(AppointmentStatus::Confirmed, Appointment::firstWhere('ulid', $sameProvider)->status);
        $this->assertStringContainsString('We couldn\'t change your appointment, so it stays Tue, Mar 2 at 9:15 AM', PatientMessage::latest('id')->first()->body);
    }

    public function test_a_write_needs_a_key_and_the_same_key_never_acts_twice(): void
    {
        $this->tool('book', $this->newCaller(), key: false)->assertStatus(428)->assertJsonPath('error.code', 'idempotency_key_required');
        $this->tool('find_slots', ['type' => 'consult', 'from_date' => '2027-03-02'], key: false)->assertOk();   // reading needs none

        $first = $this->tool('book', $this->newCaller(), key: 'call-1-book')->assertOk()->assertHeaderMissing('Idempotent-Replayed')->json();
        $again = $this->tool('book', $this->newCaller(), key: 'call-1-book')->assertOk()->assertHeader('Idempotent-Replayed', 'true')->json();

        $this->assertSame($first, $again);
        $this->assertSame(1, Appointment::count());
        $this->tool('book', $this->newCaller(['starts_at' => $this->at('2027-03-02 09:30')]), key: 'call-1-book')
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'idempotency_key_reused');
    }

    public function test_a_request_still_running_is_not_run_again_unless_it_died(): void
    {
        $client = ApiClient::withoutGlobalScopes()->sole();
        ApiIdempotencyKey::withoutGlobalScopes()->forceCreate([
            'organization_id' => $this->clinic->id, 'api_client_id' => $client->id, 'idempotency_key' => 'call-2-handoff',
            'request_hash' => hash('sha256', 'POST api/v1/agent/conversations/'.$this->conversation.'/tools/handoff '.json_encode(['reason' => 'patient_request', 'summary' => 'Wants a person.'])),
            'expires_at' => now()->addDay(),
        ]);
        $handoff = fn () => $this->tool('handoff', ['summary' => 'Wants a person.', 'reason' => 'patient_request'], key: 'call-2-handoff');

        $handoff()->assertStatus(409)->assertJsonPath('error.code', 'request_in_progress')->assertHeader('Retry-After', '2');
        $this->assertSame(0, Task::count());

        $this->travel(61)->seconds();   // the first one never finished: this retry takes over
        $handoff()->assertOk();
        $this->assertSame(1, Task::count());
    }

    public function test_a_server_error_is_not_kept_so_a_retry_can_succeed_and_says_nothing_internal(): void
    {
        $real = app(HandOffToClinic::class);   // the real one, before it is mocked
        $this->mock(HandOffToClinic::class)->shouldReceive('handle')
            ->andThrow(new RuntimeException('SQLSTATE[XX000] secret internals'))->once()
            ->shouldReceive('handle')->andReturnUsing(fn (...$arguments) => $real->handle(...$arguments));

        $failed = $this->tool('handoff', ['reason' => 'patient_request', 'summary' => 'Wants a person.'], key: 'call-3-handoff')
            ->assertStatus(500)
            ->assertJsonPath('error.code', 'server_error');
        $this->assertStringNotContainsString('SQLSTATE', $failed->getContent());
        $this->assertSame($failed->headers->get('X-Request-Id'), $failed->json('error.request_id'));
        $this->assertSame(ToolCallStatus::Error, AgentToolCall::sole()->status);

        $this->tool('handoff', ['reason' => 'patient_request', 'summary' => 'Wants a person.'], key: 'call-3-handoff')->assertOk();
        $this->assertSame(1, Task::count());
    }

    public function test_each_token_has_its_own_rate_limit(): void
    {
        $other = Organization::factory()->create();
        ApiClient::create(['organization_id' => $other->id, 'name' => 'Pulse', 'token_hash' => hash('sha256', 'vst_other'), 'scopes' => ['agent']]);

        foreach (range(1, AppServiceProvider::PULSE_REQUESTS_PER_MINUTE - 1) as $request) {   // setUp made one already
            $this->api('GET', '/api/v1/agent/tools', key: false);
        }
        $this->api('GET', '/api/v1/agent/tools', key: false)->assertStatus(429)->assertJsonPath('error.code', 'rate_limited')->assertHeader('Retry-After');

        $this->flushHeaders();
        $this->withToken('vst_other')->getJson('/api/v1/agent/tools')->assertOk();   // another clinic is not slowed down
    }

    public function test_pulse_cannot_book_what_the_clinic_keeps_for_staff(): void
    {
        $this->tool('book', $this->newCaller(['type' => 'THERAPY']))->assertJsonPath('error.code', 'type_not_bookable');
        $this->tool('book', $this->newCaller(['starts_at' => $this->at('2027-03-02 10:00')]))->assertJsonPath('error.code', 'not_available');
        $this->tool('book', $this->newCaller(['new_patient' => [...$this->newCaller()['new_patient'], 'state' => 'TX']]))->assertOk(); // no license on file: no check

        $this->provider->licenses()->create(['organization_id' => $this->clinic->id, 'state' => 'UT']);
        $this->conversation = $this->startConversation();
        $this->tool('book', $this->newCaller([
            'starts_at' => $this->at('2027-03-02 09:30'),
            'new_patient' => ['first_name' => 'Sam', 'last_name' => 'Ray', 'date_of_birth' => '1985-01-01', 'phone' => '5125550100', 'state' => 'TX'],
        ]))->assertJsonPath('error.code', 'not_available'); // not licensed in Texas
    }

    public function test_a_crisis_on_an_earlier_call_and_too_many_visits_ahead_wait_for_a_person(): void
    {
        AppointmentType::withoutGlobalScopes()->where('code', 'CONSULT')->update(['approval_policy' => ApprovalPolicy::NewPatients]);
        $this->setOrganizationSettings($this->clinic, ['auto_approve_upcoming_limit' => 2]);
        $jordan = $this->patientOnFile('+18015550142');   // one visit ahead already (Thursday)
        Appointment::factory()->create([
            'organization_id' => $this->clinic->id, 'patient_id' => $jordan->id, 'provider_id' => $this->provider->id, 'location_id' => $this->location->id,
            'status' => AppointmentStatus::Completed, 'completed_at' => '2027-02-01 16:15:00+00',
            'starts_at' => CarbonImmutable::parse('2027-02-01 16:00', 'UTC'), 'ends_at' => CarbonImmutable::parse('2027-02-01 16:15', 'UTC'),
        ]);
        $bookFor = fn (string $time) => ['type' => 'CONSULT', 'provider' => $this->provider->ulid, 'location' => $this->location->ulid, 'starts_at' => $this->at("2027-03-02 {$time}"), 'visit_mode' => 'telehealth'];
        $confirmedCall = function () {
            $this->conversation = $this->startConversation(['caller_phone' => '801-555-0142', 'caller_attestation' => 'A']);
            $this->verifyJordan()->assertJsonPath('data.code_required', false);
        };

        $confirmedCall();
        $this->tool('book', $bookFor('09:00'))->assertJsonPath('data.status', 'confirmed');   // 1 ahead: under the limit of 2
        $this->tool('book', $bookFor('09:15'))->assertJsonPath('data.status', 'requested');   // 2 ahead now
        $checks = collect(Appointment::latest('id')->first()->approval_checks)->keyBy('key');
        $this->assertFalse($checks['under_upcoming_limit']['passed']);
        $this->assertSame('2 visits ahead already: with 2 or more, a person approves', $checks['under_upcoming_limit']['label']);
        $this->assertTrue($checks['seen_recently']['passed']);

        // a crisis three days ago from Jordan's phone, by a caller who gave no name: nothing at once for 14 days, even on a calm call
        $this->setOrganizationSettings($this->clinic, ['auto_approve_upcoming_limit' => 10]);
        $this->conversation = $this->startConversation(['caller_phone' => '801-555-0142']);
        $this->tool('handoff', ['reason' => 'red_flag', 'summary' => 'Said they feel unsafe; 988 script read.', 'callback_phone' => '801.555.0142']);
        $this->travel(3)->days();
        $confirmedCall();
        $this->tool('book', ['type' => 'CONSULT', 'provider' => $this->provider->ulid, 'location' => $this->location->ulid, 'starts_at' => $this->at('2027-03-05 09:00'), 'visit_mode' => 'telehealth'])
            ->assertJsonPath('data.status', 'requested');
        $this->assertSame('A crisis call in the last 14 days', collect(Appointment::latest('id')->first()->approval_checks)->firstWhere('key', 'no_recent_crisis')['label']);
    }

    public function test_new_patients_only_books_a_confirmed_returning_caller_at_once_and_everyone_else_waits(): void
    {
        AppointmentType::withoutGlobalScopes()->where('code', 'CONSULT')->update(['approval_policy' => ApprovalPolicy::NewPatients]);
        $this->setOrganizationSettings($this->clinic, ['approval_window_hours' => 4]);
        $jordan = $this->patientOnFile('+18015550142');
        Appointment::factory()->create([
            'organization_id' => $this->clinic->id, 'patient_id' => $jordan->id, 'provider_id' => $this->provider->id, 'location_id' => $this->location->id,
            'status' => AppointmentStatus::Completed, 'completed_at' => '2027-02-01 16:15:00+00',
            'starts_at' => CarbonImmutable::parse('2027-02-01 16:00', 'UTC'), 'ends_at' => CarbonImmutable::parse('2027-02-01 16:15', 'UTC'),
        ]);
        $bookFor = fn (string $time) => ['type' => 'CONSULT', 'provider' => $this->provider->ulid, 'location' => $this->location->ulid, 'starts_at' => $this->at("2027-03-02 {$time}"), 'visit_mode' => 'telehealth'];

        // seen before and confirmed on the call (the chart's phone, caller ID confirmed): booked at once, by the clinic's rules
        $this->conversation = $this->startConversation(['caller_phone' => '801-555-0142', 'caller_attestation' => 'A']);
        $this->verifyJordan()->assertJsonPath('data.code_required', false);
        $this->tool('book', $bookFor('09:00'))->assertOk()->assertJsonPath('data.status', 'confirmed');
        $this->assertSame(AutoApprovalReason::ReturningPatient, Appointment::latest('id')->first()->auto_approved_because);
        $this->assertNull(Appointment::latest('id')->first()->approved_by_user_id);

        // the same caller after a crisis on the call: a person looks first
        $this->tool('handoff', ['reason' => 'red_flag', 'summary' => 'Said they feel unsafe; 988 script read.', 'callback_phone' => '801.555.0142']);
        $this->tool('book', $bookFor('09:15'))->assertOk()->assertJsonPath('data.status', 'requested');

        // details that match the chart, never proved: waits
        $this->conversation = $this->startConversation(['caller_phone' => '801-555-0142']);
        $this->tool('book', $this->newCaller(['starts_at' => $this->at('2027-03-02 09:30')]))->assertOk()->assertJsonPath('data.status', 'requested');

        // someone new: waits, until the clinic's window at most (4 working hours: from 8 AM, the office opens at 9, so 1 PM)
        $this->conversation = $this->startConversation(['caller_phone' => '801-555-0177']);
        $this->tool('book', $this->newCaller(['starts_at' => $this->at('2027-03-02 09:45'), 'new_patient' => [...$this->newCaller()['new_patient'], 'first_name' => 'Avery', 'phone' => '8015550177']]))
            ->assertOk()
            ->assertJsonPath('data.status', 'requested');
        $this->assertTrue(Task::where('appointment_id', Appointment::latest('id')->value('id'))->sole()->due_at->equalTo(CarbonImmutable::parse('2027-03-01 13:00', 'America/Denver')));
        $this->assertNull(Appointment::latest('id')->first()->auto_approved_because);
    }

    public function test_a_crisis_handoff_is_a_stat_task_and_keeps_who_the_caller_said_they_are(): void
    {
        $this->tool('handoff', ['reason' => 'red_flag', 'summary' => 'Caller mentioned wanting to hurt themselves; 988 script read.', 'caller_name' => '  Robin   Diaz ', 'callback_phone' => '801.555.0142'])
            ->assertOk()
            ->assertJsonPath('data.mode', 'callback');

        $task = Task::sole();
        $this->assertSame(TaskPriority::Stat, $task->priority);
        $this->assertSame('+18015550142', $task->callback_phone);
        $this->assertSame('Robin Diaz', AgentConversation::sole()->caller_name);
        $this->tool('handoff', ['reason' => 'patient_request', 'summary' => 'x', 'callback_phone' => '12'])->assertJsonPath('error.code', 'invalid_arguments');
    }

    public function test_the_conversation_keeps_what_was_said_and_ends_once(): void
    {
        $this->api('POST', "/api/v1/agent/conversations/{$this->conversation}/messages", ['messages' => [
            ['speaker' => 'patient', 'content' => 'Hi, I would like to book a consultation.'],
            ['speaker' => 'agent', 'content' => 'Happy to help. Are you a current patient?'],
        ]])->assertNoContent();
        $this->api('POST', "/api/v1/agent/conversations/{$this->conversation}/end", ['outcome' => 'answered', 'summary' => 'Asked about fees.'], key: false)
            ->assertOk()
            ->assertJsonPath('data.status', 'ended')
            ->assertHeader('X-Request-Id');
        $this->api('POST', "/api/v1/agent/conversations/{$this->conversation}/end", ['outcome' => 'abandoned'], key: false)->assertJsonPath('data.outcome', 'answered');   // ending twice changes nothing

        $conversation = AgentConversation::sole();
        $this->assertSame(['Hi, I would like to book a consultation.', 'Happy to help. Are you a current patient?'], $conversation->messages->pluck('content')->all());
        $this->tool('clinic_info')->assertStatus(409)->assertJsonPath('error.code', 'conversation_ended');
        $this->tool('teleport')->assertNotFound()->assertJsonPath('error.code', 'unknown_tool');
    }

    public function test_a_parent_calling_for_their_child_is_known_by_their_number_and_gets_the_code(): void
    {
        $texts = $this->captureTexts();
        $maya = Patient::factory()->for($this->clinic)->create(['first_name' => 'Maya', 'last_name' => 'Lopez', 'preferred_name' => null, 'date_of_birth' => '2017-05-01']);
        $maya->phones()->delete();   // a child with no phone of her own
        $maya->contacts()->create(['organization_id' => $this->clinic->id, 'is_guardian' => true, 'full_name' => 'Ana Lopez', 'relationship' => 'parent', 'phone' => '+18015550142', 'texts_agreed_at' => now()]);

        $this->tool('find_patient')->assertJsonPath('data.known_number', true)->assertJsonPath('data.patients_on_number', 1);
        $this->tool('verify_identity', ['first_name' => 'Maya', 'last_name' => 'Lopez', 'date_of_birth' => '2017-05-01'])
            ->assertJsonPath('data.verified', true)
            ->assertJsonPath('data.under_18', true)
            ->assertJsonPath('data.caller_is_guardian', true);

        $this->tool('send_code')->assertJsonPath('data.phone', 'ending in 0142');
        $this->assertSame('+18015550142', $texts[0]['to']);   // the guardian's phone on file
        $this->assertNotNull(PatientMessage::sole()->patient_contact_id);
    }

    public function test_a_new_client_under_18_is_booked_by_their_guardian_on_the_guardians_phone(): void
    {
        $this->captureTexts();
        $child = fn (array $more = []) => $this->newCaller(['new_patient' => ['first_name' => 'Maya', 'last_name' => 'Lopez', 'date_of_birth' => '2013-05-01', 'phone' => '8015550142', 'sms_consent' => true, ...$more]]);

        $this->tool('book', $child())->assertStatus(422)->assertJsonPath('error.code', 'guardian_needed');

        $this->tool('book', $child(['guardian_name' => 'Ana Lopez', 'guardian_relationship' => 'parent']))->assertSuccessful();

        app(TenantContext::class)->enter($this->clinic->id);
        $maya = Patient::sole();
        $this->assertSame(0, $maya->phones()->count());   // the number is Ana's, not Maya's
        $guardian = $maya->guardians()->sole();
        $this->assertSame(['Ana Lopez', '+18015550142'], [$guardian->full_name, $guardian->phone]);
        $this->assertTrue($guardian->takesTexts());
    }
}
