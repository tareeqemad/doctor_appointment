<?php

namespace App\Services\Mail;

use Symfony\Component\Mailer\Exception\TransportException;

/**
 * Google or Microsoft didn't take a sign-in or a message, with the HTTP status that says what kind of
 * trouble it is (MailboxError::fromApi): 401 the sign-in, 403 the account, 429 / 5xx for later.
 */
final class MailboxApiException extends TransportException
{
    public function __construct(string $message, public readonly int $httpStatus)
    {
        parent::__construct($message);
    }
}
