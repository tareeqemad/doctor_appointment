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
 * private link, and for a session, its calendar entry as it is now. From the clinic's own mailbox once
 * that is on (ClinicMailbox), with nothing of Vistora's; until then from Vistora's address.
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
        // from the clinic's own mailbox (ClinicMailbox set its address): the clinic's, with nothing of Vistora's
        $fromClinic = $this->from !== [];

        return new Content(markdown: 'mail.patient-notice', with: [
            'notice' => $this->notice,
            'brand' => $fromClinic ? $this->notice->clinic : config('app.name'),
            'brandUrl' => $fromClinic ? null : config('app.url'),
        ]);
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
