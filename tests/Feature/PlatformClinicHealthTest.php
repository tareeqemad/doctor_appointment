<?php

namespace Tests\Feature;

use App\Enums\ClinicHealth;
use App\Enums\ImportEntity;
use App\Enums\ImportStatus;
use App\Enums\PlatformRole;
use App\Models\Appointment;
use App\Models\DataImport;
use App\Models\Location;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PlatformStaff;
use App\Models\User;
use App\Support\Settings\SetupChecklist;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** The platform console: how each clinic is doing (setup, stuck imports, last sign-in), counts only. */
class PlatformClinicHealthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $owner = User::factory()->create();
        PlatformStaff::create(['user_id' => $owner->id, 'role' => PlatformRole::Owner]);
        $this->actingAs($owner);
    }

    private function import(Organization $clinic, ImportStatus $status, string $minutesAgo): DataImport
    {
        $import = DataImport::create(['organization_id' => $clinic->id, 'source_system_name' => 'SessionsHealth', 'entity' => ImportEntity::Patients, 'file_path' => 'Jordan Reyes intake.csv', 'status' => $status]);
        // the database stamps updated_at itself on every change: set aside for this one, to say when it last moved
        DB::statement('ALTER TABLE data_imports DISABLE TRIGGER data_imports_set_updated_at');
        DB::update('UPDATE data_imports SET created_at = now() - make_interval(mins => ?), updated_at = now() - make_interval(mins => ?) WHERE id = ?', [(int) $minutesAgo, (int) $minutesAgo, $import->id]);
        DB::statement('ALTER TABLE data_imports ENABLE TRIGGER data_imports_set_updated_at');

        return $import;
    }

    public function test_the_clinic_list_says_how_each_clinic_is_doing(): void
    {
        $new = Organization::factory()->create(['name' => 'A new clinic']);
        $stuck = Organization::factory()->create(['name' => 'B stuck clinic']);
        $this->import($stuck, ImportStatus::Importing, '40');   // says it's importing, hasn't moved for 40 minutes
        $busy = Organization::factory()->create(['name' => 'C busy clinic']);
        $this->import($busy, ImportStatus::Importing, '2');     // still moving: fine

        $this->get('/platform')->assertInertia(fn (Assert $page) => $page->where('attention', fn ($rows) => collect($rows)->pluck('name')->all() === ['B stuck clinic']));
        $this->get('/platform/clinics')->assertInertia(fn (Assert $page) => $page
            ->where('clinics.data.0.health.value', 'setting_up')->where('clinics.data.0.setup', ['done' => 0, 'of' => 9])->where('clinics.data.0.last_sign_in', null)
            ->where('clinics.data.1.health.value', 'needs_help')
            ->where('clinics.data.2.health.value', 'setting_up'));
    }

    public function test_a_clinic_is_quiet_once_nobody_signed_in_for_a_week_and_needs_help_before_anything_else(): void
    {
        $this->assertSame(ClinicHealth::Active, ClinicHealth::of(false, true, now()->subDays(2)));
        $this->assertSame(ClinicHealth::Quiet, ClinicHealth::of(false, true, now()->subDays(ClinicHealth::QUIET_AFTER_DAYS + 1)));
        $this->assertSame(ClinicHealth::Quiet, ClinicHealth::of(false, true, null));
        $this->assertSame(ClinicHealth::SettingUp, ClinicHealth::of(false, false, now()));
        $this->assertSame(ClinicHealth::NeedsHelp, ClinicHealth::of(true, false, null));
    }

    public function test_setup_progress_costs_the_same_few_queries_for_any_number_of_clinics(): void
    {
        $clinics = Organization::factory()->count(4)->create();
        Location::factory()->for($clinics[1])->create(['address_line1' => '1 Main St', 'phone' => '+18015550100']);

        DB::enableQueryLog();
        SetupChecklist::progress([$clinics[0]->id]);
        $forOne = count(DB::getQueryLog());
        DB::flushQueryLog();
        $progress = SetupChecklist::progress($clinics->pluck('id')->all());

        $this->assertSame($forOne, count(DB::getQueryLog()));
        $this->assertSame(1, $progress[$clinics[1]->id]['done'] - $progress[$clinics[0]->id]['done']);   // the location step, done by the second only
    }

    public function test_a_clinic_page_shows_its_setup_use_and_imports_never_a_client(): void
    {
        $clinic = Organization::factory()->create(['name' => 'Calm Mind']);   // a random name could hold the client's
        Location::factory()->for($clinic)->create(['address_line1' => '1 Main St', 'phone' => '+18015550100']);
        $client = Patient::factory()->for($clinic)->create(['first_name' => 'Jordan', 'last_name' => 'Reyes']);
        Appointment::factory()->for($clinic)->create(['patient_id' => $client->id, 'starts_at' => now()->addDays(3), 'ends_at' => now()->addDays(3)->addHour(), 'status' => 'confirmed']);
        $this->import($clinic, ImportStatus::Failed, '60');

        $response = $this->get("/platform/clinics/{$clinic->ulid}")->assertInertia(fn (Assert $page) => $page
            ->where('health.health.value', 'needs_help')
            ->where('setup.1', ['label' => 'Add a location with its address and phone', 'done' => true])
            ->where('activity', ['clients' => 1, 'booked_last_30_days' => 1, 'ahead' => 1])
            ->where('imports.0.what', 'Clients')->where('imports.0.from', 'SessionsHealth')->where('imports.0.is_stuck', true)
            ->where('imports.0.status.label', 'Stopped partway'));

        $this->assertStringNotContainsString('Reyes', $response->getContent());   // not the client, not the file named after them
    }
}
