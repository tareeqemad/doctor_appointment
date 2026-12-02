<?php

namespace App\Mail;

use App\Support\Messaging\CalendarEntry;
use App\Support\Messaging\PatientNotice;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * A clinic's email to a client who agreed to its emails (MessagePatient): its words, a button for the
 * private link, and for a session, its calendar entry as it is now. From the platform's address, in the
 * clinic's name.
 */
class PatientEmail extends Mailable
{
    public function __construct(public PatientNotice $notice) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "{$this->notice->clinic}: {$this->notice->subject}");
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.patient-notice', with: ['notice' => $this->notice]);
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        // only a session that was confirmed is in their calendar (or goes there): a request never was
        if ($this->notice->appointment?->confirmed_at === null) {
            return [];
        }
        $calendar = CalendarEntry::for($this->notice->appointment, $this->notice->privacy);

        return [Attachment::fromData(fn () => $calendar, 'session.ics')->withMime('text/calendar; charset=UTF-8; method='.(str_contains($calendar, 'METHOD:CANCEL') ? 'CANCEL' : 'PUBLISH'))];
    }
}
