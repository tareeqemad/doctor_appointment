<?php

namespace App\Services\Mail;

use RuntimeException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Throwable;

/**
 * A clinic's mailbox didn't take a message (or a sign-in), said for the clinic and sorted by what it
 * means for the next one:
 *
 *  - about the account: the sign-in (the password, a revoked token) or the sender is refused; every
 *    message would fail alike, so sending pauses (CheckEmail);
 *  - for later: the server is busy or out of reach; the message is tried again;
 *  - otherwise this one message (an address that doesn't exist, a message it rejects) fails alone.
 */
final class MailboxError extends RuntimeException
{
    private const SIGN_IN = 'sign_in';

    private const ACCOUNT = 'account';

    private const LATER = 'later';

    private const MESSAGE = 'message';

    private function __construct(string $message, private string $kind, public readonly int $smtpCode = 0, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }

    public static function from(TransportExceptionInterface $error): self
    {
        if ($error instanceof MailboxApiException) {
            return self::fromApi($error->getMessage(), $error->httpStatus);
        }
        $said = $error->getMessage();
        $code = (int) $error->getCode();

        return match (true) {
            str_contains($said, 'Failed to authenticate') || in_array($code, [530, 534, 535], true) => new self('The mail server didn’t accept the password. If 2-step sign-in is on for this mailbox, use an app password.', self::SIGN_IN, $code, $error),
            str_contains($said, 'STARTTLS') || str_contains($said, 'SSL') || str_contains($said, 'certificate') => new self('The mail server’s encryption didn’t match these settings: try STARTTLS on port 587, or SSL/TLS on 465.', self::ACCOUNT, $code, $error),
            $code === 0 || ($code >= 400 && $code < 500) => new self(self::unreachable($said), self::LATER, $code, $error),
            (bool) preg_match('/sender|from address|not owned|relay|not allowed to send/i', $said) => new self('The mail server won’t send as this address with this sign-in. Use the mailbox’s own address, or an alias it may send as.', self::ACCOUNT, $code, $error),
            default => new self('The mail server refused it: '.self::serverSaid($said), self::MESSAGE, $code, $error),
        };
    }

    /** One message from Google or Microsoft: about the account (its sign-in), for later, or this message. */
    public static function fromApi(string $message, int $httpStatus): self
    {
        return new self($message, match (true) {
            $httpStatus === 401 => self::SIGN_IN,
            $httpStatus === 403 => self::ACCOUNT,
            $httpStatus === 429 || $httpStatus >= 500 || $httpStatus === 0 => self::LATER,
            default => self::MESSAGE,
        });
    }

    public function isAboutTheAccount(): bool
    {
        return $this->kind === self::SIGN_IN || $this->kind === self::ACCOUNT;
    }

    /** The password or sign-in itself was refused. */
    public function isSignInRefused(): bool
    {
        return $this->kind === self::SIGN_IN;
    }

    public function isForLater(): bool
    {
        return $this->kind === self::LATER;
    }

    private static function unreachable(string $said): string
    {
        return preg_match('/host "([^"]+)"|"([^"]+)" timed out/', $said, $host)
            ? 'Couldn’t reach '.preg_replace('#^\w+://#', '', $host[1] ?: $host[2]).': check the server and port, or try again in a few minutes.'
            : 'The mail server is busy or out of reach for now: '.self::serverSaid($said);
    }

    /** The server's own words, short, on one line. */
    private static function serverSaid(string $said): string
    {
        return mb_strimwidth(trim((string) preg_replace('/\s+/', ' ', $said)), 0, 160, '…');
    }
}
