<?php

namespace Tests\Feature;

use App\Enums\PlatformRole;
use App\Http\Responses\ApiError;
use App\Models\ConstantDetail;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PlatformStaff;
use App\Models\Subscription;
use App\Models\User;
use App\Support\Database\CorePkg;
use App\Support\Database\DatabaseRefusal;
use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The rules the database itself enforces (docs/DATABASE.md §3 and §6).
 */
class DatabaseConstraintsTest extends TestCase
{
    use RefreshDatabase;

    /** @var array{organization_id: int, patient_id: int, provider_id: int, location_id: int, appointment_type_id: int} */
    private array $clinic;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clinic = $this->createClinic();
    }

    public function test_a_provider_cannot_be_booked_twice_for_overlapping_time(): void
    {
        $this->book('2026-12-07 09:00', '2026-12-07 09:30');

        $this->assertRejected('23P01', fn () => $this->book('2026-12-07 09:15', '2026-12-07 09:45'));
    }

    public function test_back_to_back_appointments_are_allowed(): void
    {
        $this->book('2026-12-07 09:00', '2026-12-07 09:30');
        $this->book('2026-12-07 09:30', '2026-12-07 10:00');

        $this->assertSame(2, DB::table('appointments')->count());
    }

    public function test_buffers_are_part_of_the_blocked_time(): void
    {
        $this->book('2026-12-07 09:00', '2026-12-07 09:30', ['buffer_after_minutes' => 10]);

        $this->assertRejected('23P01', fn () => $this->book('2026-12-07 09:30', '2026-12-07 10:00'));
    }

    public function test_wave_scheduling_uses_a_second_concurrency_slot(): void
    {
        $this->book('2026-12-07 09:00', '2026-12-07 09:30');
        $this->book('2026-12-07 09:00', '2026-12-07 09:30', ['concurrency_slot' => 2]);

        $this->assertSame(2, DB::table('appointments')->count());
    }

    public function test_cancelled_and_overbooked_appointments_do_not_block_the_slot(): void
    {
        $this->book('2026-12-07 09:00', '2026-12-07 09:30', ['status' => 'cancelled', 'cancelled_at' => now()]);
        $this->book('2026-12-07 09:00', '2026-12-07 09:30');
        $this->book('2026-12-07 09:00', '2026-12-07 09:30', ['is_overbooked' => true]);

        $this->assertSame(3, DB::table('appointments')->count());
    }

    public function test_a_pending_hold_needs_an_expiry(): void
    {
        $this->assertRejected('23514', fn () => $this->book('2026-12-07 09:00', '2026-12-07 09:30', [
            'status' => 'pending',
            'hold_expires_at' => null,
        ]));
    }

    public function test_the_same_idempotency_key_books_only_once(): void
    {
        $this->book('2026-12-07 09:00', '2026-12-07 09:30', ['idempotency_key' => 'agent-retry-1']);

        $this->assertRejected('23505', fn () => $this->book('2026-12-07 11:00', '2026-12-07 11:30', ['idempotency_key' => 'agent-retry-1']));
    }

    public function test_a_row_cannot_point_at_another_organizations_patient(): void
    {
        $otherClinic = Organization::factory()->create();

        $this->assertRejected('23503', fn () => DB::table('patient_phones')->insert([
            'organization_id' => $otherClinic->id,
            'patient_id' => $this->clinic['patient_id'],
            'phone_type' => 'mobile',
            'number' => 'x',
            'number_hash' => str_repeat('a', 64),
        ]));
    }

    public function test_the_app_role_only_sees_the_current_organizations_patients(): void
    {
        $otherClinic = Organization::factory()->create();
        Patient::factory()->for($otherClinic)->create();

        $this->actAsAppRole($this->clinic['organization_id']);
        $visible = DB::table('patients')->pluck('organization_id')->unique()->all();

        $this->actAsAppRole(null);
        $visibleWithoutTenant = DB::table('patients')->count();
        DB::statement('RESET ROLE');

        $this->assertSame([$this->clinic['organization_id']], $visible);
        $this->assertSame(0, $visibleWithoutTenant);
    }

    public function test_the_app_role_cannot_write_into_another_organization(): void
    {
        $otherClinic = Organization::factory()->create();
        $this->actAsAppRole($this->clinic['organization_id']);

        $this->assertRejected('42501', fn () => DB::table('payers')->insert([
            'organization_id' => $otherClinic->id,
            'name' => 'Sneaky Payer',
        ]));

        DB::statement('RESET ROLE');
    }

    public function test_history_tables_are_insert_only_for_the_app_role(): void
    {
        $conversationId = DB::table('agent_conversations')->insertGetId([
            'organization_id' => $this->clinic['organization_id'], 'ulid' => (string) Str::ulid(),
            'channel' => 'voice', 'direction' => 'inbound', 'status' => 'active', 'llm_model' => 'test',
        ]);
        DB::table('agent_messages')->insert([
            'organization_id' => $this->clinic['organization_id'], 'agent_conversation_id' => $conversationId,
            'speaker' => 'patient', 'content' => 'x',
        ]);

        $this->actAsAppRole($this->clinic['organization_id']);

        $this->assertRejected('42501', fn () => DB::table('agent_messages')->update(['content' => 'rewritten']));

        DB::statement('RESET ROLE');
    }

    public function test_created_and_updated_times_come_from_the_database_clock(): void
    {
        $locationId = $this->clinic['location_id'];
        DB::table('locations')->where('id', $locationId)->update(['updated_at' => '2000-01-01 00:00:00+00']);

        $row = DB::table('locations')->where('id', $locationId)->first(['created_at', 'updated_at']);

        $this->assertNotNull($row->created_at);
        $this->assertStringStartsWith(now()->format('Y'), $row->updated_at);
    }

    public function test_clinics_read_their_subscription_but_cannot_change_it_or_see_platform_staff(): void
    {
        $subscription = Subscription::factory()->create(['organization_id' => $this->clinic['organization_id']]);
        Subscription::factory()->create();
        PlatformStaff::create(['user_id' => User::factory()->create()->id, 'role' => PlatformRole::Owner]);

        $this->actAsAppRole($this->clinic['organization_id']);
        $visible = DB::table('subscriptions')->pluck('id')->all();
        DB::statement('RESET ROLE');
        $this->assertSame([$subscription->id], $visible);

        $this->actAsAppRole($this->clinic['organization_id']);
        $this->assertRejected('42501', fn () => DB::table('subscriptions')->where('id', $subscription->id)->update(['provider_seats' => 99]));
        $this->actAsAppRole($this->clinic['organization_id']);
        $this->assertRejected('42501', fn () => DB::table('plans')->update(['price_per_provider_cents' => 0]));
        $this->actAsAppRole($this->clinic['organization_id']);
        $this->assertRejected('42501', fn () => DB::table('platform_staff')->count());
        DB::statement('RESET ROLE');
    }

    public function test_lookup_values_get_updated_at_from_the_database_clock(): void
    {
        $detail = ConstantDetail::factory()->create(['organization_id' => $this->clinic['organization_id']]);
        DB::table('constant_details')->where('id', $detail->id)->update(['name' => 'Renamed', 'updated_at' => '2000-01-01 00:00:00+00']);

        $this->assertStringStartsWith(now()->format('Y'), DB::table('constant_details')->where('id', $detail->id)->value('updated_at'));
    }

    public function test_an_appointment_reason_must_belong_to_its_appointment_type(): void
    {
        $otherTypeId = DB::table('appointment_types')->insertGetId([
            'organization_id' => $this->clinic['organization_id'], 'name' => 'Physical', 'code' => 'PE',
            'category' => 'annual', 'default_duration_minutes' => 45,
        ]);
        $reasonId = DB::table('visit_reasons')->insertGetId([
            'organization_id' => $this->clinic['organization_id'], 'name' => 'Annual physical', 'appointment_type_id' => $otherTypeId,
        ]);

        $this->assertRejected('23503', fn () => $this->book('2026-12-07 09:00', '2026-12-07 09:30', ['visit_reason_id' => $reasonId]));
    }

    public function test_a_follow_up_is_fulfilled_by_a_visit_of_the_same_patient(): void
    {
        $appointmentId = $this->book('2026-12-07 09:00', '2026-12-07 09:30');
        $otherPatient = Patient::factory()->create(['organization_id' => $this->clinic['organization_id']]);

        $this->assertRejected('23503', fn () => DB::table('follow_up_requests')->insert([
            'organization_id' => $this->clinic['organization_id'], 'patient_id' => $otherPatient->id,
            'appointment_type_id' => $this->clinic['appointment_type_id'], 'appointment_id' => $appointmentId,
            'source' => 'checkout', 'due_on' => '2027-03-01', 'window_starts_on' => '2027-02-15', 'window_ends_on' => '2027-03-15',
            'status' => 'scheduled',
        ]));
    }

    public function test_a_cancelled_appointment_needs_the_time_it_was_cancelled(): void
    {
        $this->assertRejected('23514', fn () => $this->book('2026-12-07 09:00', '2026-12-07 09:30', ['status' => 'cancelled']));
    }

    public function test_a_column_only_accepts_the_values_of_its_enum(): void
    {
        $this->assertRejected('23514', fn () => $this->book('2026-12-07 09:00', '2026-12-07 09:30', ['booked_by_type' => 'carrier_pigeon']));
    }

    public function test_a_patient_has_only_one_primary_phone(): void
    {
        // The patient factory already gave the patient a primary phone.
        $this->assertRejected('23505', fn () => DB::table('patient_phones')->insert([
            'organization_id' => $this->clinic['organization_id'],
            'patient_id' => $this->clinic['patient_id'],
            'phone_type' => 'home',
            'number' => 'x',
            'number_hash' => str_repeat('b', 64),
            'is_primary' => true,
        ]));
    }

    public function test_a_scheduled_follow_up_must_point_at_its_appointment(): void
    {
        $this->assertRejected('23514', fn () => DB::table('follow_up_requests')->insert([
            'organization_id' => $this->clinic['organization_id'],
            'patient_id' => $this->clinic['patient_id'],
            'appointment_type_id' => $this->clinic['appointment_type_id'],
            'source' => 'checkout',
            'due_on' => '2027-03-01',
            'window_starts_on' => '2027-02-15',
            'window_ends_on' => '2027-03-15',
            'status' => 'scheduled',
        ]));
    }

    public function test_a_member_cannot_get_a_role_of_another_organization(): void
    {
        $otherClinic = Organization::factory()->create();
        $theirRole = DB::table('roles')->insertGetId([
            'organization_id' => $otherClinic->id, 'name' => 'Their role', 'slug' => 'theirs', 'permissions' => '[]',
        ]);
        $builtInRole = DB::table('roles')->insertGetId([
            'organization_id' => null, 'name' => 'Front desk', 'slug' => 'front_desk', 'permissions' => '[]', 'is_system' => true,
        ]);
        $userId = DB::table('users')->insertGetId(['name' => 'Staff', 'email' => 'staff@example.test', 'password' => 'x']);
        $membership = DB::table('organization_user')->insertGetId(['organization_id' => $this->clinic['organization_id'], 'user_id' => $userId]);

        $assign = fn (int $roleId) => DB::table('organization_user_role')->insert([
            'organization_id' => $this->clinic['organization_id'], 'organization_user_id' => $membership, 'role_id' => $roleId,
        ]);

        $assign($builtInRole);
        $this->assertRejected('23503', fn () => $assign($theirRole));
    }

    public function test_a_clinic_cannot_take_over_or_delete_a_built_in_role(): void
    {
        $builtIn = DB::table('roles')->insertGetId([
            'organization_id' => null, 'name' => 'Front desk', 'slug' => 'front_desk', 'permissions' => '[]', 'is_system' => true,
        ]);

        $this->actAsAppRole($this->clinic['organization_id']);
        $visible = DB::table('roles')->where('id', $builtIn)->exists();
        $updated = DB::table('roles')->where('id', $builtIn)->update(['organization_id' => $this->clinic['organization_id']]);
        $deleted = DB::table('roles')->where('id', $builtIn)->delete();
        DB::statement('RESET ROLE');

        $this->assertTrue($visible);
        $this->assertSame(0, $updated);
        $this->assertSame(0, $deleted);
        $this->assertNull(DB::table('roles')->where('id', $builtIn)->value('organization_id'));
    }

    public function test_the_audit_log_partition_cannot_be_read_directly(): void
    {
        $this->actAsAppRole($this->clinic['organization_id']);

        $this->assertRejected('42501', fn () => DB::table('audit_logs_default')->count());

        DB::statement('RESET ROLE');
    }

    public function test_a_sign_in_event_without_a_clinic_can_be_logged_but_not_read_back(): void
    {
        $this->actAsAppRole(null);
        DB::table('audit_logs')->insert(['action' => 'login', 'occurred_at' => now(), 'row_hash' => str_repeat('c', 64)]);
        $readable = DB::table('audit_logs')->count();
        DB::statement('RESET ROLE');

        $this->assertSame(0, $readable);
        $this->assertSame(1, DB::table('audit_logs')->whereNull('organization_id')->count());
    }

    public function test_a_message_delivery_status_can_change_but_its_text_cannot(): void
    {
        $messageId = DB::table('patient_messages')->insertGetId([
            'organization_id' => $this->clinic['organization_id'], 'ulid' => (string) Str::ulid(), 'patient_id' => $this->clinic['patient_id'],
            'direction' => 'outbound', 'channel' => 'sms', 'author_type' => 'system', 'body' => 'x', 'status' => 'queued',
        ]);

        $this->actAsAppRole($this->clinic['organization_id']);
        $updated = DB::table('patient_messages')->where('id', $messageId)->update(['status' => 'delivered']);
        $this->assertRejected('42501', fn () => DB::table('patient_messages')->where('id', $messageId)->update(['body' => 'changed']));
        DB::statement('RESET ROLE');

        $this->assertSame(1, $updated);
    }

    public function test_a_reminder_goes_once_to_each_person_and_its_status_says_only_whether_it_went(): void
    {
        $appointmentId = $this->book('2026-12-07 09:00', '2026-12-07 09:30');
        $reminder = fn (string $status) => DB::table('appointment_reminders')->insertGetId([
            'organization_id' => $this->clinic['organization_id'], 'appointment_id' => $appointmentId, 'scheduled_at' => '2026-12-06 09:00', 'status' => $status,
        ]);

        $this->assertRejected('23514', fn () => $reminder('failed'));   // whether a text failed is its message's status, not the reminder's
        $sent = $reminder('sent');
        $recipient = fn () => DB::table('appointment_reminder_recipients')->insert(['organization_id' => $this->clinic['organization_id'], 'appointment_reminder_id' => $sent, 'patient_id' => $this->clinic['patient_id']]);
        $recipient();
        $this->assertRejected('23505', $recipient);
    }

    public function test_a_plan_clinics_are_on_cannot_change_its_price(): void
    {
        $plan = Subscription::factory()->create()->plan;

        $this->assertRejected('23001', fn () => DB::table('plans')->where('id', $plan->id)->update(['price_per_provider_cents' => 1]));
        DB::table('plans')->where('id', $plan->id)->update(['name' => 'Renamed']);

        $this->assertSame('Renamed', $plan->fresh()->name);
    }

    public function test_a_refusal_reaches_people_as_its_sentence_never_as_sql(): void
    {
        $plan = Subscription::factory()->create()->plan;
        $fromPackage = $this->assertRejected('23001', fn () => DB::table('plans')->where('id', $plan->id)->update(['price_per_provider_cents' => 1]));
        $fromCheck = $this->assertRejected('23514', fn () => $this->book('2026-12-07 09:00', '2026-12-07 09:30', ['status' => 'cancelled']));

        $sentence = "Plan {$plan->code} has subscriptions: its price terms cannot change";
        $this->assertSame($sentence, DatabaseRefusal::from($fromPackage)->message);
        $this->assertSame("That change breaks one of the clinic's rules.", DatabaseRefusal::from($fromCheck)->message);

        $screen = $this->app->make(ExceptionHandler::class)->render(Request::create('/settings', 'POST'), $fromPackage);
        $this->assertTrue($screen->isRedirect());
        $this->assertSame($sentence, session('error'));
        $this->assertSame(409, ApiError::status($fromPackage));
    }

    public function test_a_conversation_takes_the_location_of_the_number_it_came_in_on(): void
    {
        $otherLocationId = DB::table('locations')->insertGetId([
            'organization_id' => $this->clinic['organization_id'], 'ulid' => (string) Str::ulid(), 'name' => 'Lakeside', 'timezone' => 'America/New_York',
        ]);
        $numberId = DB::table('organization_phone_numbers')->insertGetId([
            'organization_id' => $this->clinic['organization_id'], 'location_id' => $this->clinic['location_id'], 'number' => '+15550100001',
        ]);
        $conversation = fn (array $overrides) => DB::table('agent_conversations')->insertGetId([
            'organization_id' => $this->clinic['organization_id'], 'ulid' => (string) Str::ulid(), 'organization_phone_number_id' => $numberId,
            'channel' => 'voice', 'direction' => 'inbound', 'status' => 'active', 'llm_model' => 'test', ...$overrides,
        ]);

        $this->assertRejected('23514', fn () => $conversation(['location_id' => $otherLocationId]));
        $conversationId = $conversation([]);

        $this->assertSame($this->clinic['location_id'], DB::table('agent_conversations')->where('id', $conversationId)->value('location_id'));
    }

    public function test_a_clinic_number_finds_its_clinic_before_any_clinic_is_chosen(): void
    {
        DB::table('organization_phone_numbers')->insert([
            'organization_id' => $this->clinic['organization_id'], 'location_id' => $this->clinic['location_id'], 'number' => '+15550100000',
        ]);

        $this->actAsAppRole(null);
        $found = CorePkg::tenantForInboundNumber('+15550100000');
        DB::statement('RESET ROLE');

        $this->assertSame($this->clinic['organization_id'], $found->organization_id);
        $this->assertSame($this->clinic['location_id'], $found->location_id);
    }

    public function test_a_patient_cannot_have_two_overlapping_primary_policies(): void
    {
        $payerId = DB::table('payers')->insertGetId(['organization_id' => $this->clinic['organization_id'], 'name' => 'Aetna']);
        $policy = fn (string $startsOn, string $endsOn) => DB::table('insurance_policies')->insert([
            'organization_id' => $this->clinic['organization_id'], 'patient_id' => $this->clinic['patient_id'], 'payer_id' => $payerId,
            'coverage_order' => 'primary', 'member_number' => 'x', 'starts_on' => $startsOn, 'ends_on' => $endsOn,
        ]);

        $policy('2025-01-01', '2025-12-31');
        $policy('2026-01-01', '2026-12-31');

        $this->assertRejected('23P01', fn () => $policy('2026-06-01', '2027-05-31'));
    }

    public function test_blocks_of_a_schedule_template_cannot_overlap(): void
    {
        $templateId = DB::table('schedule_templates')->insertGetId([
            'organization_id' => $this->clinic['organization_id'], 'provider_id' => $this->clinic['provider_id'],
            'location_id' => $this->clinic['location_id'], 'name' => 'Week', 'starts_on' => '2026-12-01', 'ulid' => (string) Str::ulid(),
        ]);
        $block = fn (string $from, string $to) => DB::table('schedule_template_blocks')->insert([
            'organization_id' => $this->clinic['organization_id'], 'schedule_template_id' => $templateId,
            'day_of_week' => 1, 'start_time' => $from, 'end_time' => $to, 'block_type' => 'open',
        ]);

        $block('09:00', '12:00');
        $block('12:00', '13:00');

        $this->assertRejected('23P01', fn () => $block('11:30', '12:30'));
    }

    public function test_a_concurrency_slot_is_bounded_and_a_hold_needs_an_end(): void
    {
        $this->assertRejected('23514', fn () => $this->book('2026-12-07 09:00', '2026-12-07 09:30', ['concurrency_slot' => 11]));
        $this->assertRejected('23514', fn () => $this->book('2026-12-07 10:00', '2026-12-07 10:30', ['status' => 'pending']));
    }

    /** @param  array<string, mixed>  $overrides */
    private function book(string $startsAt, string $endsAt, array $overrides = []): int
    {
        return DB::table('appointments')->insertGetId([
            'organization_id' => $this->clinic['organization_id'],
            'ulid' => (string) Str::ulid(),
            'patient_id' => $this->clinic['patient_id'],
            'provider_id' => $this->clinic['provider_id'],
            'location_id' => $this->clinic['location_id'],
            'appointment_type_id' => $this->clinic['appointment_type_id'],
            'status' => 'confirmed',
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'booked_by_type' => 'system',
            ...$overrides,
        ]);
    }

    /** Runs the statement in a savepoint so the failure doesn't abort the test transaction. */
    private function assertRejected(string $sqlState, callable $statement): QueryException
    {
        try {
            DB::transaction($statement);
        } catch (QueryException $exception) {
            $this->assertSame($sqlState, $exception->getCode());

            return $exception;
        }

        $this->fail("Expected the database to reject the statement with SQLSTATE {$sqlState}.");
    }

    private function actAsAppRole(?int $organizationId): void
    {
        DB::statement('SET LOCAL ROLE '.RowLevelSecurity::RUNTIME_ROLE);
        CorePkg::enterOrganization($organizationId, untilTransactionEnds: true);
    }

    /** @return array{organization_id: int, patient_id: int, provider_id: int, location_id: int, appointment_type_id: int} */
    private function createClinic(): array
    {
        $patient = Patient::factory()->create();
        $organizationId = $patient->organization_id;

        $locationId = DB::table('locations')->insertGetId([
            'organization_id' => $organizationId,
            'ulid' => (string) Str::ulid(),
            'name' => 'Main Street',
            'timezone' => 'America/New_York',
        ]);

        $providerId = DB::table('providers')->insertGetId([
            'organization_id' => $organizationId,
            'ulid' => (string) Str::ulid(),
            'first_name' => 'Ada',
            'last_name' => 'Lovelace',
        ]);

        $appointmentTypeId = DB::table('appointment_types')->insertGetId([
            'organization_id' => $organizationId,
            'name' => 'Follow-up',
            'code' => 'FU',
            'category' => 'follow_up',
            'default_duration_minutes' => 30,
        ]);

        return [
            'organization_id' => $organizationId,
            'patient_id' => $patient->id,
            'provider_id' => $providerId,
            'location_id' => $locationId,
            'appointment_type_id' => $appointmentTypeId,
        ];
    }
}
