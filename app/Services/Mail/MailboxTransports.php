<?php

namespace App\Services\Mail;

use App\Enums\MailboxSignIn;
use App\Enums\SmtpSecurity;
use App\Models\ClinicEmailAccount;
use Illuminate\Support\Facades\Mail;
use LogicException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Transport\Smtp\SmtpTransport;
use Symfony\Component\Mailer\Transport\TransportInterface;

/**
 * How a message reaches a clinic's mailbox to be sent from it: its mail server, signed in with its
 * password (Google and Microsoft sign-in come next). Swapped for a fake in tests.
 */
class MailboxTransports
{
    public function for(ClinicEmailAccount $account): TransportInterface
    {
        return match ($account->sign_in) {
            MailboxSignIn::Password => $this->smtp($account->smtp_host, $account->smtp_port, $account->smtp_security, $account->username, $account->secret),
            default => throw new LogicException("Sending with {$account->sign_in->value} sign-in isn't here yet."),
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
     * Signs in to the server and out again, sending nothing.
     *
     * @throws MailboxError
     */
    public function check(TransportInterface $transport): void
    {
        if (! $transport instanceof SmtpTransport) {
            return;
        }

        try {
            $transport->start();
            $transport->stop();
        } catch (TransportExceptionInterface $error) {
            throw MailboxError::from($error);
        }
    }
}
