<?php

namespace Tests\Feature;

use App\Actions\Access\InstallSystemRoles;
use App\Enums\PlatformRole;
use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\PlatformStaff;
use App\Models\Role;
use App\Models\User;
use App\Notifications\StaffInvitation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** The platform console: support for a clinic's staff, as the clinic's own rules allow. */
class PlatformClinicStaffTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        (new InstallSystemRoles)->handle();
        $this->owner = User::factory()->create();
        PlatformStaff::create(['user_id' => $this->owner->id, 'role' => PlatformRole::Owner]);
        $this->actingAs($this->owner);
    }

    private function admin(Organization $clinic, array $user = []): OrganizationUser
    {
        $membership = OrganizationUser::create(['organization_id' => $clinic->id, 'user_id' => User::factory()->create($user)->id, 'is_active' => true]);
        $membership->roles()->attach(Role::whereNull('organization_id')->where('slug', InstallSystemRoles::CLINIC_ADMIN)->value('id'), ['organization_id' => $clinic->id]);

        return $membership;
    }

    public function test_a_clinic_page_lists_its_staff(): void
    {
        $clinic = Organization::factory()->create();
        $this->admin($clinic, ['name' => 'Danielle Szasz', 'email' => 'hello@example.com']);

        $this->get("/platform/clinics/{$clinic->ulid}")->assertInertia(fn (Assert $page) => $page
            ->where('staff.0.name', 'Danielle Szasz')->where('staff.0.email', 'hello@example.com')->where('staff.0.roles', 'Clinic admin')
            ->where('staff.0.last_sign_in', null)->where('staff.0.has_two_factor', false));
    }

    public function test_someone_locked_out_gets_a_password_for_one_sign_in_shown_once(): void
    {
        $clinic = Organization::factory()->create();
        $member = $this->admin($clinic);

        $response = $this->post("/platform/clinics/{$clinic->ulid}/staff/{$member->id}/temporary-password");

        $password = $response->getSession()->get('temporary_password')['password'];
        $user = $member->user->fresh();
        $this->assertTrue(Hash::check($password, $user->password));
        $this->assertTrue($user->is_password_temporary);   // they choose their own at once
        $this->assertTrue(AuditLog::where('organization_id', $clinic->id)->where('subject_type', 'organization_user')->where('subject_id', $member->id)->exists());   // in the clinic's audit trail
    }

    public function test_a_platform_staff_member_is_never_given_a_password_this_way(): void
    {
        $clinic = Organization::factory()->create();
        $member = $this->admin($clinic);
        PlatformStaff::create(['user_id' => $member->user_id, 'role' => PlatformRole::Support]);

        $this->post("/platform/clinics/{$clinic->ulid}/staff/{$member->id}/temporary-password")->assertForbidden();
    }

    public function test_access_goes_off_and_back_on_but_never_leaves_a_clinic_without_an_admin(): void
    {
        $clinic = Organization::factory()->create();
        $only = $this->admin($clinic);
        $this->admin(Organization::factory()->create());   // another clinic's admin doesn't count for this one

        $this->patch("/platform/clinics/{$clinic->ulid}/staff/{$only->id}/access", ['is_active' => false])->assertSessionHasErrors('role');
        $this->assertTrue($only->fresh()->is_active);

        $second = $this->admin($clinic);
        $this->patch("/platform/clinics/{$clinic->ulid}/staff/{$second->id}/access", ['is_active' => false])->assertSessionHas('success');
        $this->assertFalse($second->fresh()->is_active);
        $this->patch("/platform/clinics/{$clinic->ulid}/staff/{$second->id}/access", ['is_active' => true]);
        $this->assertTrue($second->fresh()->is_active);
    }

    public function test_an_invitation_is_sent_again_and_a_member_of_another_clinic_is_not_found(): void
    {
        Notification::fake();
        $clinic = Organization::factory()->create();
        $member = $this->admin($clinic);
        $elsewhere = $this->admin(Organization::factory()->create());

        $this->post("/platform/clinics/{$clinic->ulid}/staff/{$member->id}/invitation")->assertSessionHas('success');
        Notification::assertSentTo($member->user, StaffInvitation::class);
        $this->post("/platform/clinics/{$clinic->ulid}/staff/{$elsewhere->id}/invitation")->assertNotFound();
    }
}
