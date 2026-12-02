<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** The test email from a clinic's own mailbox (Settings → Email): a code to type back, so email goes on only once one arrived. */
class MailboxTest extends Mailable
{
    public function __construct(public string $clinic, public string $code) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "{$this->clinic}: your email test code is {$this->code}");
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.mailbox-test');
    }
}
