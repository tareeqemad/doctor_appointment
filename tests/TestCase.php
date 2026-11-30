<?php

namespace Tests;

use App\Actions\Access\InstallSystemRoles;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** Sign in as a new staff member of the clinic with one built-in role (clinic admin by default). */
    protected function signInToClinic(?Organization $clinic = null, string $role = InstallSystemRoles::CLINIC_ADMIN): User
    {
        $clinic ??= Organization::factory()->create();
        (new InstallSystemRoles)->handle();

        $user = User::factory()->create();
        $membership = OrganizationUser::create(['organization_id' => $clinic->id, 'user_id' => $user->id, 'is_active' => true]);
        $membership->roles()->attach(Role::whereNull('organization_id')->where('slug', $role)->value('id'), ['organization_id' => $clinic->id]);

        $this->actingAs($user);

        return $user;
    }
}
