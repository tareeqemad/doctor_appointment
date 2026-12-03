<?php

namespace App\Support\Platform;

use App\Enums\ClinicHealth;
use App\Models\DataImport;
use App\Models\Organization;
use App\Models\OrganizationMessagingAccount;
use App\Support\Settings\SetupChecklist;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * How each clinic is doing, for the platform console: how far its setup got, whether an import of its
 * is stuck, when its staff last signed in, and whether its texting is on; and from those, its health (ClinicHealth). Counts and
 * dates only, never a patient's details. A few queries for any number of clinics.
 */
final class ClinicHealthReport
{
    /**
     * @param  Collection<int, Organization>  $clinics
     * @return array<int, array{health: ClinicHealth, setup: array{done: int, of: int}, has_stuck_import: bool, last_sign_in_at: ?CarbonImmutable, texting: ?OrganizationMessagingAccount}>
     */
    public static function for(Collection $clinics): array
    {
        $ids = $clinics->pluck('id')->all();
        $setup = SetupChecklist::progress($ids);
        $stuck = DataImport::stuck()->whereIn('organization_id', $ids)->distinct()->pluck('organization_id')->flip();
        $texting = OrganizationMessagingAccount::whereIn('organization_id', $ids)->get(['organization_id', 'status', 'paused_reason'])->keyBy('organization_id');
        $lastSignIn = Organization::whereIn('organizations.id', $ids)->withMax('users as last_sign_in_at', 'users.last_login_at')->pluck('last_sign_in_at', 'id');

        return collect($ids)->mapWithKeys(function (int $id) use ($setup, $stuck, $lastSignIn, $texting) {
            $signedIn = $lastSignIn[$id] ? CarbonImmutable::parse($lastSignIn[$id]) : null;

            return [$id => [
                'health' => ClinicHealth::of($stuck->has($id), $setup[$id]['done'] === $setup[$id]['of'], $signedIn),
                'setup' => $setup[$id],
                'has_stuck_import' => $stuck->has($id),
                'last_sign_in_at' => $signedIn,
                'texting' => $texting->get($id),   // its own Twilio account (status, why paused); null: not connected
            ]];
        })->all();
    }
}
