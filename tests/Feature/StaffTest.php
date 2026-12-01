<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\User;
use App\Notifications\StaffInvitation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Settings → Staff & roles: inviting the team, their roles, and turning someone off. */
class StaffTest extends TestCase
{
    use RefreshDatabase;

    private Organization $clinic;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->clinic = Organization::factory()->create(['name' => 'Calm Mind']);
        $this->admin = $this->signInToClinic($this->clinic);
    }

    private function member(User $user): OrganizationUser
    {
        return OrganizationUser::withoutGlobalScopes()->where('organization_id', $this->clinic->id)->where('user_id', $user->id)->sole();
    }

    public function test_someone_new_is_invited_and_chooses_a_password_within_a_week(): void
    {
        $this->post('/settings/staff', ['name' => 'Elijah Szasz', 'email' => 'Elijah@Example.com', 'role' => 'front_desk'])->assertSessionHas('success');

        $elijah = User::where('email', 'elijah@example.com')->sole();
        $this->assertSame('front_desk', $this->member($elijah)->roles()->sole()->slug);
        $link = null;
        Notification::assertSentTo($elijah, StaffInvitation::class, function (StaffInvitation $invitation) use (&$link) {
            $link = $invitation->passwordLink;

            return $invitation->clinic === 'Calm Mind';
        });
        $this->get('/settings/staff')->assertInertia(fn (Assert $page) => $page->where('members.data', fn ($members) => collect($members)->contains(fn ($m) => $m['name'] === 'Elijah Szasz' && $m['is_pending'])));

        // three days later (a reset link would be long gone): the invitation still sets the password
        $this->travel(3)->days();
        $this->post('/logout');
        parse_str(parse_url($link, PHP_URL_QUERY), $query);
        $token = basename(parse_url($link, PHP_URL_PATH));
        $this->post('/reset-password', ['token' => $token, 'email' => $query['email'], 'invited' => true, 'password' => 'Calm-Mind-2027', 'password_confirmation' => 'Calm-Mind-2027'])
            ->assertRedirect('/login');
        $this->post('/login', ['email' => 'elijah@example.com', 'password' => 'Calm-Mind-2027']);
        $this->assertAuthenticatedAs($elijah);
    }

    public function test_someone_from_another_clinic_is_added_and_just_signs_in(): void
    {
        $known = User::factory()->create(['email' => 'dana@example.com', 'last_login_at' => now()]);

        $this->post('/settings/staff', ['name' => 'Dana', 'email' => 'dana@example.com', 'role' => 'provider'])->assertSessionHas('success');
        $this->post('/settings/staff', ['name' => 'Dana', 'email' => 'dana@example.com', 'role' => 'provider'])->assertSessionHasErrors('email');   // already on the team

        $this->assertSame(1, User::where('email', 'dana@example.com')->count());
        Notification::assertSentTo($known, StaffInvitation::class, fn (StaffInvitation $invitation) => $invitation->passwordLink === null);
    }

    public function test_a_member_is_turned_off_but_the_clinic_always_keeps_someone_to_manage_it(): void
    {
        $this->put("/settings/staff/{$this->member($this->admin)->id}", ['role' => 'front_desk', 'is_active' => true])
            ->assertSessionHasErrors(['role' => "You can't remove your own access to the team. Ask another admin."]);

        $this->post('/settings/staff', ['name' => 'Sam', 'email' => 'sam@example.com', 'role' => 'front_desk']);
        $sam = $this->member(User::where('email', 'sam@example.com')->sole());
        $this->put("/settings/staff/{$sam->id}", ['role' => 'front_desk', 'is_active' => false])->assertSessionHas('success');
        $this->assertFalse($sam->fresh()->is_active);

        $this->actingAs($sam->user)->get('/dashboard')->assertForbidden();   // no active clinic left for them
    }

    public function test_only_someone_who_manages_staff_sees_the_team(): void
    {
        $this->signInToClinic($this->clinic, 'front_desk');

        $this->get('/settings/staff')->assertForbidden();
        $this->post('/settings/staff', ['name' => 'X', 'email' => 'x@example.com', 'role' => 'clinic_admin'])->assertForbidden();
    }
}
