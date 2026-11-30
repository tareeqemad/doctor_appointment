<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\Patient;
use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
        $appointmentId = $this->book('2026-12-07 09:00', '2026-12-07 09:30');
        DB::table('appointment_status_changes')->insert([
            'organization_id' => $this->clinic['organization_id'],
            'appointment_id' => $appointmentId,
            'to_status' => 'confirmed',
            'changed_via' => 'staff',
            'changed_at' => now(),
        ]);

        $this->actAsAppRole($this->clinic['organization_id']);

        $this->assertRejected('42501', fn () => DB::table('appointment_status_changes')->update(['to_status' => 'cancelled']));

        DB::statement('RESET ROLE');
    }

    public function test_a_cancelled_appointment_needs_the_time_it_was_cancelled(): void
    {
        $this->assertRejected('23514', fn () => $this->book('2026-12-07 09:00', '2026-12-07 09:30', ['status' => 'cancelled']));
    }

    public function test_a_column_only_accepts_the_values_of_its_enum(): void
    {
        $this->assertRejected('23514', fn () => $this->book('2026-12-07 09:00', '2026-12-07 09:30', ['booked_via' => 'carrier_pigeon']));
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
            'booked_via' => 'staff',
            ...$overrides,
        ]);
    }

    /** Runs the statement in a savepoint so the failure doesn't abort the test transaction. */
    private function assertRejected(string $sqlState, callable $statement): void
    {
        try {
            DB::transaction($statement);
            $this->fail("Expected the database to reject the statement with SQLSTATE {$sqlState}.");
        } catch (QueryException $exception) {
            $this->assertSame($sqlState, $exception->getCode());
        }
    }

    private function actAsAppRole(?int $organizationId): void
    {
        DB::statement('SET LOCAL ROLE '.RowLevelSecurity::RUNTIME_ROLE);
        DB::select('SELECT set_config(?, ?, true)', [RowLevelSecurity::SETTING, (string) $organizationId]);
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
