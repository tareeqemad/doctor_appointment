<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Organization;
use App\Models\User;
use Database\Seeders\DemoClinicSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoClinicSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_demo_clinic_is_ready_to_sign_in_to(): void
    {
        $this->seed(DemoClinicSeeder::class);

        $sunrise = Organization::where('name', 'Sunrise Family Clinic')->sole();
        $admin = User::where('email', 'admin@sunrise.test')->sole();

        $this->assertGreaterThan(300, Appointment::where('organization_id', $sunrise->id)->count());
        $this->assertCount(2, $admin->clinics());
        $this->assertContains('settings.manage', $admin->permissionsIn($sunrise->id));
        $this->assertNotContains('settings.manage', User::where('email', 'frontdesk@sunrise.test')->sole()->permissionsIn($sunrise->id));
        $this->assertSame(5, Organization::count());
    }
}
