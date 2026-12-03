<?php

namespace App\Services\Mail;

use App\Actions\Email\CheckEmail;
use App\Enums\ConnectionStatus;
use App\Models\OrganizationEmailAccount;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailer;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * Sends one email to a client for a clinic:
 *
 *  - from its own mailbox once that is on (Settings → Email): its address and name, through its
 *    provider. When the mailbox refuses the account itself (a changed password, a revoked sign-in),
 *    it is checked (CheckEmail): sending pauses and the clinic's admins are told why;
 *  - from Vistora while it has none on (not connected, or connected and not turned on yet);
 *  - never from Vistora in place of a mailbox that is paused: that would send under another name.
 */
class ClinicMailbox
{
    public function __construct(private MailboxTransports $transports) {}

    /**
     * @return ?string the message id
     *
     * @throws EmailUnavailable the clinic's mailbox is paused
     * @throws MailboxError the clinic's mailbox didn't take this message
     */
    public function send(int $organizationId, string $to, Mailable $mail): ?string
    {
        $account = OrganizationEmailAccount::where('organization_id', $organizationId)->first();
        if ($account === null || $account->status === ConnectionStatus::Off) {
            return Mail::to($to)->send($mail)?->getMessageId();
        }
        if ($account->status === ConnectionStatus::Paused) {
            throw new EmailUnavailable($account->paused_reason);
        }

        try {
            return $this->mailerFor($account)->to($to)->send($mail->from($account->address, $account->sender_name))?->getMessageId();
        } catch (TransportExceptionInterface $failure) {
            $error = MailboxError::from($failure);
            if ($error->isAboutTheAccount()) {
                // a refused sign-in is tried again (it pauses when that fails too); a mailbox that signs in and still won't send pauses as it said
                app(CheckEmail::class)->handle($account, because: $error->isSignInRefused() ? null : $error->getMessage());
            }

            throw $error;
        }
    }

    /** A mailer that sends through this mailbox (its address goes on each message). */
    public function mailerFor(OrganizationEmailAccount $account): Mailer
    {
        return new Mailer('clinic-mailbox', app('view'), $this->transports->for($account), app('events'));
    }
}
