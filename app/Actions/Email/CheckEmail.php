<?php

namespace App\Actions\Email;

use App\Enums\ConnectionStatus;
use App\Enums\Permission;
use App\Models\Organization;
use App\Models\OrganizationEmailAccount;
use App\Models\User;
use App\Notifications\ConnectionNeedsAttention;
use App\Services\Mail\MailboxError;
use App\Services\Mail\MailboxTransports;
use Illuminate\Support\Facades\Notification;

/**
 * Signs in to the clinic's own mailbox, sending nothing: email that was on pauses when the mailbox
 * refuses the account (and the clinic's admins are emailed why); email that paused comes back on
 * once it signs in again. A server out of reach decides nothing. Run daily (ClinicChore::CheckEmail:
 * a mailbox is never asked so often it locks), on "Check now", and when a send is refused for the
 * account.
 */
class CheckEmail
{
    public function __construct(private MailboxTransports $transports) {}

    /**
     * @param  ?string  $because  why it can't send, already known (a mailbox that signs in and still won't send): no sign-in to ask
     * @return ?string why it can't send, or null
     */
    public function handle(OrganizationEmailAccount $account, ?string $because = null): ?string
    {
        $wasOn = $account->status === ConnectionStatus::On;
        $why = $because;
        if ($because === null) {
            try {
                $this->transports->check($this->transports->for($account));
            } catch (MailboxError $error) {
                if (! $error->isAboutTheAccount()) {
                    $account->update(['checked_at' => now()]);

                    return $error->getMessage();
                }
                $why = $error->getMessage();
            }
        }

        $account->checked_at = now();
        if ($why !== null && $account->status === ConnectionStatus::On) {
            $account->fill(['status' => ConnectionStatus::Paused, 'paused_reason' => mb_substr($why, 0, 200)]);
        } elseif ($why === null && $account->status === ConnectionStatus::Paused) {
            $account->fill(['status' => ConnectionStatus::On, 'paused_reason' => null]);
        }
        $account->save();

        if ($wasOn && $account->status === ConnectionStatus::Paused) {
            Notification::send(User::withPermissionIn(Permission::SettingsManage, $account->organization_id)->get(), new ConnectionNeedsAttention(
                Organization::find($account->organization_id)->name,
                'email to clients is paused',
                "Your mailbox {$account->address} stopped sending: {$why}",
                'Meanwhile nothing goes by email: clients get texts where they agreed to them, and the messages that must reach them become calls in your inbox. Sign in again in Settings → Email.',
                'settings.email',
            ));
        }

        return $why;
    }
}
