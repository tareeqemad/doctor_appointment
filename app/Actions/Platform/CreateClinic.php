<?php

namespace App\Actions\Platform;

use App\Actions\Access\InstallSystemRoles;
use App\Actions\Settings\InstallDefaultConstants;
use App\Actions\Settings\InstallDefaultEscalationRules;
use App\Enums\SubscriptionStatus;
use App\Models\Location;
use App\Models\Organization;
use App\Models\OrganizationSettings;
use App\Models\OrganizationUser;
use App\Models\Plan;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\User;
use App\Models\WorkQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * Signs a new clinic up from the platform console: the clinic and its first location, its admin
 * (invited by email to set a password), the specialties it offers, built-in roles, default lookup lists
 * and a trial subscription.
 */
class CreateClinic
{
    public function __construct(
        private InstallSystemRoles $installSystemRoles,
        private InstallDefaultConstants $installDefaultConstants,
        private InstallDefaultEscalationRules $installDefaultEscalationRules,
    ) {}

    /**
     * @param  array{name: string, timezone: string, location_name: string, admin_name: string, admin_email: string, plan_id: int, provider_seats: int, specialties: list<string>}  $data
     */
    public function handle(array $data): Organization
    {
        [$organization, $admin] = DB::transaction(function () use ($data) {
            $organization = Organization::create(['name' => $data['name'], 'timezone' => $data['timezone']]);
            foreach ($data['specialties'] as $specialty) {
                $organization->offerSpecialty($specialty);
            }

            Location::create([
                'organization_id' => $organization->id,
                'name' => $data['location_name'],
                'timezone' => $data['timezone'],
            ]);

            WorkQueue::create(['organization_id' => $organization->id, 'name' => WorkQueue::FRONT_DESK]);
            OrganizationSettings::create(['organization_id' => $organization->id]);   // every setting at its default

            $this->installSystemRoles->handle();
            $this->installDefaultConstants->handle($organization);
            $this->installDefaultEscalationRules->handle($organization);

            $admin = User::firstOrCreate(
                ['email' => Str::lower($data['admin_email'])],
                ['name' => $data['admin_name'], 'password' => Str::password(40)],   // replaced when they accept the invitation
            );

            $membership = OrganizationUser::create([
                'organization_id' => $organization->id,
                'user_id' => $admin->id,
                'is_active' => true,
                'invited_at' => now(),
            ]);
            $membership->roles()->attach(
                Role::whereNull('organization_id')->where('slug', InstallSystemRoles::CLINIC_ADMIN)->value('id'),
                ['organization_id' => $organization->id],
            );

            $this->startTrial($organization, Plan::findOrFail($data['plan_id']), $data['provider_seats']);

            return [$organization, $admin];
        });

        // A new admin is invited to set a password (after the commit, so the link finds them).
        // Someone who already has an account just sees the new clinic when they sign in.
        if ($admin->wasRecentlyCreated) {
            Password::sendResetLink(['email' => $admin->email]);
        }

        return $organization;
    }

    private function startTrial(Organization $organization, Plan $plan, int $seats): void
    {
        $trialEndsOn = today()->addDays($plan->trial_days);

        Subscription::create([
            'organization_id' => $organization->id,
            'plan_id' => $plan->id,
            'status' => $plan->trial_days > 0 ? SubscriptionStatus::Trialing : SubscriptionStatus::Active,
            'provider_seats' => $seats,
            'trial_ends_on' => $plan->trial_days > 0 ? $trialEndsOn : null,
            'current_period_starts_on' => today(),
            'current_period_ends_on' => $plan->trial_days > 0 ? $trialEndsOn : today()->addMonth(),
        ]);
    }
}
