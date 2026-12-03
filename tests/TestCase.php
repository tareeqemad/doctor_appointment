<?php

namespace Tests;

use App\Actions\Access\InstallSystemRoles;
use App\Models\Organization;
use App\Models\OrganizationSettings;
use App\Models\OrganizationUser;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    /** @var list<string> passwords the fake breach service reports as leaked */
    protected array $breachedPasswords = [];

    /** Tests never reach the network: the password breach check is answered from $breachedPasswords. */
    protected function setUp(): void
    {
        parent::setUp();

        // Tests travel in time to age data (a text that expired, a day that passed), not to leave the
        // screen: the lock screen is off here, and ScreenLockTest turns it on to test it.
        config(['session.lock_after' => 0]);

        Http::preventStrayRequests();
        Http::fake(['api.pwnedpasswords.com/range/*' => function (Request $request) {
            $prefix = substr($request->url(), -5);
            $leaked = collect($this->breachedPasswords)->map(fn (string $password) => strtoupper(sha1($password)))
                ->filter(fn (string $hash) => str_starts_with($hash, $prefix))
                ->map(fn (string $hash) => substr($hash, 5).':4213');

            return Http::response($leaked->implode("\n"));
        }]);
    }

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

    /** How a clinic works, set directly (tests of other features); Settings pages have their own tests. */
    protected function setOrganizationSettings(Organization $clinic, array $values): void
    {
        OrganizationSettings::withoutGlobalScopes()->updateOrCreate(['organization_id' => $clinic->id], $values);
    }
}
