<?php

namespace App\Services\Mail;

use App\Models\OrganizationEmailAccount;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;

/** Sends through a mailbox the clinic signed in to with its provider (OAuthMailbox): the whole message as built, attachments and all. */
final class MailApiTransport extends AbstractTransport
{
    public function __construct(private OrganizationEmailAccount $account, private OAuthMailbox $api)
    {
        parent::__construct();
    }

    /** @throws MailboxApiException the sign-in doesn't work any more */
    public function checkSignIn(): void
    {
        $this->api->accessToken($this->account, fresh: true);
    }

    protected function doSend(SentMessage $message): void
    {
        $id = $this->api->send($this->account, $message->toString());
        if ($id !== '') {
            $message->setMessageId($id);
        }
    }

    public function __toString(): string
    {
        return strtolower($this->api->name()).'+api://'.$this->account->address;
    }
}
