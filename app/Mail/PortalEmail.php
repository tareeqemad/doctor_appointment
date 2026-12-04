<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * An email about a client's portal account: the invitation (from the clinic's own mailbox once that is on,
 * ClinicMailbox) or a sign-in code (from Vistora: an account belongs to no one clinic). It says only that
 * the portal exists, and who invited them: nothing about their care.
 */
class PortalEmail extends Mailable
{
    public function __construct(
        public string $heading,
        public string $body,
        public ?string $actionLabel = null,
        public ?string $actionUrl = null,
        public ?string $code = null,
        public ?string $clinic = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->clinic ? "{$this->clinic}: {$this->heading}" : $this->heading);
    }

    public function content(): Content
    {
        // from the clinic's own mailbox (ClinicMailbox set its address): the clinic's, with nothing of Vistora's
        $fromClinic = $this->from !== [] && $this->clinic !== null;

        return new Content(markdown: 'mail.portal', with: [
            'brand' => $fromClinic ? $this->clinic : config('app.name'),
            'brandUrl' => $fromClinic ? null : config('app.url'),
        ]);
    }
}
