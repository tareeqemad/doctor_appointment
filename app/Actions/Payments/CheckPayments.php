<?php

namespace App\Actions\Payments;

use App\Enums\Permission;
use App\Enums\StripePermission;
use App\Models\Organization;
use App\Models\OrganizationPaymentAccount;
use App\Models\User;
use App\Notifications\ConnectionNeedsAttention;
use App\Services\Payments\StripeClient;
use App\Services\Payments\StripeError;
use Illuminate\Support\Facades\Notification;

/**
 * Asks Stripe what the clinic's key may do now, and keeps what it may not (missing_permissions): the
 * settings show it, the Settings home lists it among what needs the clinic, a chart doesn't ask
 * Stripe for what the key can't read. When a permission goes missing, the clinic's admins are
 * emailed once (not again while it stays missing). Stripe out of reach, or refusing the key itself,
 * decides nothing: what was known stays. Run daily (ClinicChore::CheckPayments), on "Check again" and
 * "Read customers again", and when Stripe refuses a read for want of a permission.
 */
class CheckPayments
{
    /** @return ?string what the key is missing, in words; null when it has all it needs */
    public function handle(OrganizationPaymentAccount $account): ?string
    {
        try {
            $missing = StripeClient::for($account)->missingPermissions();
        } catch (StripeError $error) {
            $account->update(['checked_at' => now()]);

            return $error->getMessage();
        }

        return $this->keep($account, $missing);
    }

    /**
     * What a refusal just proved, without asking Stripe again: the key lacks this one.
     */
    public function lacking(OrganizationPaymentAccount $account, StripePermission $permission): void
    {
        if (! $account->lacks($permission)) {
            $this->keep($account, [...$account->missing_permissions->all(), $permission]);
        }
    }

    /**
     * In words: "The Vistora key in Stripe is missing Charges: Read."
     *
     * @param  list<StripePermission>  $missing
     */
    public static function sentence(array $missing): ?string
    {
        if ($missing === []) {
            return null;
        }
        $names = collect($missing)->map(fn (StripePermission $permission) => $permission->label());

        return 'The Vistora key in Stripe is missing '.$names->join(', ', ' and ').'.';
    }

    /** @param  list<StripePermission>  $missing */
    private function keep(OrganizationPaymentAccount $account, array $missing): ?string
    {
        $missing = array_values(array_filter(StripePermission::cases(), fn (StripePermission $permission) => in_array($permission, $missing, true)));   // as Stripe's key page lists them
        $newly = array_values(array_filter($missing, fn (StripePermission $permission) => ! $account->lacks($permission)));
        $account->update(['missing_permissions' => $missing, 'checked_at' => now()]);
        if ($newly !== []) {
            $this->tellAdmins($account, $newly);
        }

        return self::sentence($missing);
    }

    /** @param  list<StripePermission>  $newly  what the key lacks since this check */
    private function tellAdmins(OrganizationPaymentAccount $account, array $newly): void
    {
        $meanwhile = 'Until it is added, '.collect($newly)->map(fn (StripePermission $permission) => $permission->without())->join('; ', '; and ')
            .'. In Stripe: Developers → API keys → the Vistora key → Edit, and give it '.collect($newly)->map(fn (StripePermission $permission) => $permission->label())->join(', ', ' and ').'.';

        Notification::send(
            User::withPermissionIn(Permission::SettingsManage, $account->organization_id)->get(),
            new ConnectionNeedsAttention(Organization::find($account->organization_id)->name, 'Stripe needs one more permission', self::sentence($newly), $meanwhile, 'settings.payments'),
        );
    }
}
