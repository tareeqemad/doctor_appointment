<?php

namespace Tests\Feature;

use App\Enums\AuditAction;
use App\Enums\PlatformRole;
use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\PlatformStaff;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Platform staff do what their role allows: billing the money, support the clinics and the system, the owner all. */
class PlatformRolesTest extends TestCase
{
    use RefreshDatabase;

    private function as(PlatformRole $role): User
    {
        $user = User::factory()->create();
        PlatformStaff::create(['user_id' => $user->id, 'role' => $role]);
        $this->actingAs($user);

        return $user;
    }

    public function test_support_helps_clinics_and_keeps_the_system_running_but_never_touches_money(): void
    {
        $subscription = Subscription::factory()->create();
        $this->as(PlatformRole::Support);

        $this->get('/platform/clinics')->assertOk()->assertInertia(fn (Assert $page) => $page->where('platformCan', ['billing' => false, 'support' => true, 'security' => false, 'messages' => false]));
        $this->get('/platform/system')->assertOk();
        $this->get('/platform/plans')->assertForbidden();
        $this->put("/platform/clinics/{$subscription->organization->ulid}/subscription", ['plan_id' => $subscription->plan_id, 'status' => 'active', 'provider_seats' => 9])->assertForbidden();
        $this->get('/platform/security')->assertForbidden();
    }

    public function test_billing_handles_plans_and_subscriptions_but_not_clinics_staff_or_the_system(): void
    {
        $clinic = Organization::factory()->create();
        $this->as(PlatformRole::Billing);

        $this->get('/platform/plans')->assertOk();
        $this->get("/platform/clinics/{$clinic->ulid}")->assertOk();   // everyone sees the clinics
        $this->get('/platform/system')->assertForbidden();
        $this->patch("/platform/clinics/{$clinic->ulid}/status", ['is_active' => false])->assertForbidden();
        $this->post('/platform/clinics', ['name' => 'X'])->assertForbidden();
        $this->assertTrue($clinic->fresh()->is_active);
    }

    public function test_the_owner_sees_sign_in_trouble_across_clinics_never_what_anyone_opened(): void
    {
        $clinic = Organization::factory()->create(['name' => 'Wise Mind']);
        $someone = User::factory()->create(['email' => 'danielle@example.com']);
        AuditLog::create(['organization_id' => null, 'action' => AuditAction::LoginFailed, 'changes' => ['email' => 'danielle@example.com'], 'ip_address' => '203.0.113.9']);
        AuditLog::create(['organization_id' => $clinic->id, 'user_id' => $someone->id, 'action' => AuditAction::Login]);
        AuditLog::create(['organization_id' => $clinic->id, 'user_id' => $someone->id, 'action' => AuditAction::View, 'subject_type' => 'patient', 'subject_id' => 1]);
        $this->as(PlatformRole::Owner);

        $this->get('/platform/security')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('platform/Security')
            ->where('totals.0', ['label' => 'Signed in', 'value' => 1, 'tone' => 'success'])
            ->where('totals.1.value', 1)                                   // wrong password
            ->has('events', 1)                                             // the wrong password; not the sign-in, not the chart opened
            ->where('events.0.what.label', 'Wrong password')->where('events.0.who', 'danielle@example.com')
            ->where('events.0.from', '203.0.113.9')->where('events.0.clinic', null));
    }

    public function test_someone_no_longer_on_the_platform_staff_can_do_nothing_there(): void
    {
        $user = $this->as(PlatformRole::Owner);
        PlatformStaff::where('user_id', $user->id)->update(['is_active' => false]);

        $this->get('/platform')->assertForbidden();
        $this->assertNull($user->fresh()->platformRole());
    }
}
