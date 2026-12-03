<?php

namespace App\Services\Mail;

use App\Enums\MailboxSignIn;
use App\Enums\SmtpSecurity;
use App\Models\OrganizationEmailAccount;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Transport\Smtp\SmtpTransport;
use Symfony\Component\Mailer\Transport\TransportInterface;

/**
 * How a message reaches a clinic's mailbox to be sent from it: its mail server, signed in with its
 * password, or through Google or Microsoft, signed in with them (OAuthMailbox). Swapped for a fake in tests.
 */
class MailboxTransports
{
    public function for(OrganizationEmailAccount $account): TransportInterface
    {
        return match ($account->sign_in) {
            MailboxSignIn::Password => $this->smtp($account->smtp_host, $account->smtp_port, $account->smtp_security, $account->username, $account->secret),
            MailboxSignIn::Google, MailboxSignIn::Microsoft => new MailApiTransport($account, OAuthMailbox::for($account->sign_in)),
        };
    }

    public function smtp(string $host, int $port, SmtpSecurity $security, string $username, string $password): TransportInterface
    {
        return Mail::createSymfonyTransport([
            'transport' => 'smtp',
            'scheme' => $security === SmtpSecurity::Ssl ? 'smtps' : 'smtp',
            'host' => $host,
            'port' => $port,
            'username' => $username,
            'password' => $password,
            'require_tls' => $security === SmtpSecurity::Tls,   // never the password over an unencrypted connection
            'timeout' => config('mailboxes.timeout'),
        ]);
    }

    /**
     * Signs in and out again, sending nothing: to the mail server, or to Google / Microsoft for a new token.
     *
     * @throws MailboxError
     */
    public function check(TransportInterface $transport): void
    {
        try {
            if ($transport instanceof SmtpTransport) {
                $transport->start();
                $transport->stop();
            } elseif ($transport instanceof MailApiTransport) {
                $transport->checkSignIn();
            }
        } catch (TransportExceptionInterface $error) {
            throw MailboxError::from($error);
        }
    }
}
