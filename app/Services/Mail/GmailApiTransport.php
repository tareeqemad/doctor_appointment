<?php

namespace App\Services\Mail;

use App\Models\ClinicEmailAccount;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;

/** Sends through a clinic's Gmail as itself (GmailApi): the whole message as built, attachments and all. */
final class GmailApiTransport extends AbstractTransport
{
    public function __construct(private ClinicEmailAccount $account, private GmailApi $gmail)
    {
        parent::__construct();
    }

    /** @throws MailboxApiException the sign-in doesn't work any more */
    public function checkSignIn(): void
    {
        $this->gmail->accessToken($this->account, fresh: true);
    }

    protected function doSend(SentMessage $message): void
    {
        $message->setMessageId($this->gmail->send($this->account, $message->toString()));
    }

    public function __toString(): string
    {
        return 'gmail+api://'.$this->account->address;
    }
}
