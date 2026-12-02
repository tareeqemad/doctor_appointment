<?php

namespace Tests\Feature;

use App\Models\AgentEscalationRule;
use App\Models\Appointment;
use App\Models\AppointmentType;
use App\Models\FormTemplate;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientMessage;
use App\Models\Task;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\WiseMindClinicSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TrialClinicTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_trial_clinic_is_ready_with_nothing_made_up(): void
    {
        $this->seed(WiseMindClinicSeeder::class);
        app(TenantContext::class)->enter(Organization::where('name', WiseMindClinicSeeder::NAME)->value('id'));

        // her practice, set up: the session types, the forms (not in use until she puts her own words in), Pulse's rules (hers to approve)
        $this->assertSame(['CHECKIN', 'COACHING', 'CONSULT', 'COUPLES', 'INTAKE', 'INTENSIVE', 'THERAPY'], AppointmentType::orderBy('code')->pluck('code')->all());
        $this->assertSame(3, FormTemplate::where('is_active', false)->count());
        $this->assertFalse(AgentEscalationRule::whereNotNull('approved_at')->exists());

        // and no one made up: her clients come from SessionsHealth
        $this->assertSame(0, Patient::count() + Appointment::count() + PatientMessage::count() + Task::count());
        $this->assertTrue(User::where('email', 'hello@thewisemindgroup.com')->sole()->is_password_temporary);
    }

    public function test_someone_handed_a_password_chooses_their_own_before_anything_else(): void
    {
        $user = $this->signInToClinic();
        $user->forceFill(['password' => 'Handed-Over-2026', 'is_password_temporary' => true])->save();

        $this->get('/dashboard')->assertRedirect('/account/password');
        $this->get('/patients')->assertRedirect('/account/password');
        $this->post('/account/password', ['password' => 'Handed-Over-2026', 'password_confirmation' => 'Handed-Over-2026'])->assertSessionHasErrors('password');

        // a full page load into the app (its own root view and libraries), not a visit inside the sign-in page
        $this->post('/account/password', ['password' => 'Only-Mine-2026x', 'password_confirmation' => 'Only-Mine-2026x'], ['X-Inertia' => 'true'])
            ->assertStatus(409)->assertHeader('X-Inertia-Location', url('/dashboard'));
        $this->assertFalse($user->fresh()->is_password_temporary);
        $this->get('/dashboard')->assertOk();
        $this->get('/account/password')->assertRedirect('/dashboard');
    }
}
