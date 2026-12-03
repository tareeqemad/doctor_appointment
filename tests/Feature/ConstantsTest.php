<?php

namespace Tests\Feature;

use App\Actions\Settings\InstallDefaultConstants;
use App\Models\ConstantDetail;
use App\Models\Organization;
use App\Support\Database\CorePkg;
use App\Support\Tenancy\RowLevelSecurity;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ConstantsTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_new_organization_gets_the_default_lists(): void
    {
        $clinic = Organization::factory()->create();

        (new InstallDefaultConstants)->handle($clinic);
        $this->actAsAppRole($clinic);

        $this->assertSame(['value' => 'patient_request', 'label' => 'Patient request'], constants('cancellation_reasons')[0]);
        $this->assertContains('es', constant_codes('languages'));
        $this->assertSame('Spanish', constant_name('languages', 'es'));
    }

    public function test_installing_again_keeps_the_clinics_edits(): void
    {
        $clinic = Organization::factory()->create();
        (new InstallDefaultConstants)->handle($clinic);
        ConstantDetail::where('code', 'weather')->update(['name' => 'Snow storm']);

        (new InstallDefaultConstants)->handle($clinic);
        $this->actAsAppRole($clinic);

        $this->assertSame('Snow storm', constant_name('cancellation_reasons', 'weather'));
        $this->assertCount(8, constants('cancellation_reasons'));
    }

    public function test_retired_values_are_not_offered_but_still_have_a_name(): void
    {
        $clinic = Organization::factory()->create();
        (new InstallDefaultConstants)->handle($clinic);
        ConstantDetail::where('code', 'weather')->update(['is_active' => false]);

        $this->actAsAppRole($clinic);

        $this->assertNotContains('weather', constant_codes('cancellation_reasons'));
        $this->assertSame('Weather', constant_name('cancellation_reasons', 'weather'));
        $this->assertSame('unknown_code', constant_name('cancellation_reasons', 'unknown_code'));
    }

    public function test_each_organization_only_sees_its_own_values(): void
    {
        $clinic = Organization::factory()->create();
        $otherClinic = Organization::factory()->create();
        (new InstallDefaultConstants)->handle($clinic);
        (new InstallDefaultConstants)->handle($otherClinic);
        ConstantDetail::where('organization_id', $otherClinic->id)->where('code', 'other')->update(['name' => 'Other clinic only']);

        $this->actAsAppRole($clinic);

        $this->assertCount(8, constants('cancellation_reasons'));
        $this->assertSame('Other', constant_name('cancellation_reasons', 'other'));
    }

    public function test_the_database_names_a_code_from_the_current_clinics_list(): void
    {
        $clinic = Organization::factory()->create();
        $otherClinic = Organization::factory()->create();
        (new InstallDefaultConstants)->handle($clinic);
        (new InstallDefaultConstants)->handle($otherClinic);
        ConstantDetail::where('organization_id', $otherClinic->id)->where('code', 'other')->update(['name' => 'Other clinic only']);

        $this->actAsAppRole($clinic);

        $this->assertSame('Other', CorePkg::lookupName('cancellation_reasons', 'other'));
        $this->assertNull(CorePkg::lookupName('cancellation_reasons', 'unknown_code'));
    }

    /** The current organization, as the app sees it (TenantContext) and as Postgres sees it (RLS). */
    private function actAsAppRole(Organization $organization): void
    {
        app(TenantContext::class)->organizationId = $organization->id;
        DB::statement('SET LOCAL ROLE '.RowLevelSecurity::RUNTIME_ROLE);
        CorePkg::enterOrganization($organization->id, untilTransactionEnds: true);
    }

    protected function tearDown(): void
    {
        DB::statement('RESET ROLE');

        parent::tearDown();
    }
}
