<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\Patient;
use App\Support\Database\CorePkg;
use App\Support\Tenancy\RowLevelSecurity;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
use Tests\TestCase;

/**
 * The app works as its runtime login, a member of app_runtime that row-level security applies to;
 * only building and seeding the schema runs as its owner (config/database.php, docs/DATABASE.md §2).
 */
class RuntimeLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_building_and_seeding_the_schema_run_as_its_owner(): void
    {
        foreach (['migrate:fresh', 'db:seed'] as $command) {
            DB::setDefaultConnection('pgsql');
            event(new CommandStarting($command, new ArrayInput([]), new NullOutput));

            $this->assertSame('migrator', DB::getDefaultConnection(), $command);
        }

        DB::setDefaultConnection('pgsql');
        event(new CommandStarting('queue:work', new ArrayInput([]), new NullOutput));
        $this->assertSame('pgsql', DB::getDefaultConnection(), 'Everything else works as the runtime login.');
    }

    public function test_signing_in_works_as_the_runtime_login_before_any_clinic_is_chosen(): void
    {
        $user = $this->signInToClinic();
        auth()->logout();

        $this->actAsRuntimeLogin();

        $this->post(route('login'), ['email' => $user->email, 'password' => 'password'])->assertSessionHasNoErrors();

        $this->assertAuthenticatedAs($user);
    }

    public function test_a_clinic_screen_works_as_the_runtime_login_and_shows_only_its_clinic(): void
    {
        $clinic = Organization::factory()->create();
        Patient::factory()->count(2)->create(['organization_id' => $clinic->id]);
        Patient::factory()->for(Organization::factory())->create();
        $this->signInToClinic($clinic);

        $this->actAsRuntimeLogin();

        $this->get(route('patients.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('total', 2));

        CorePkg::enterOrganization($clinic->id, untilTransactionEnds: true);
        $this->assertSame([$clinic->id], DB::table('patients')->distinct()->pluck('organization_id')->all(), 'RLS hides other clinics, whatever the query.');
    }

    /**
     * Works as the runtime login would: this connection takes app_runtime's rights, and the platform console
     * keeps a login of its own (in tests it otherwise shares this connection, and would take the role too).
     */
    private function actAsRuntimeLogin(): void
    {
        config(['database.connections.platform_own' => config('database.connections.migrator'), 'database.platform' => 'platform_own']);
        DB::statement('SET LOCAL ROLE '.RowLevelSecurity::RUNTIME_ROLE);
    }
}
