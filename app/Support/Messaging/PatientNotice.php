<?php

namespace App\Support\Messaging;

use App\Enums\MessagePrivacy;
use App\Models\Appointment;
use App\Models\OrganizationSettings;
use App\Models\PatientMessage;

/**
 * One thing the clinic tells a client, said once and sent the way that reaches them (MessagePatient): its
 * words, a private link to act on it, the session it is about, and how much it may say (MessagePrivacy:
 * the calendar entry says no more than the words). A text is the words, the link and (when
 * asked) how to opt out; an email adds a subject and, for a session, its calendar entry (CalendarEntry).
 * The words are the minimum (clinic, day, time, provider): nothing clinical, in either.
 */
final class PatientNotice
{
    public function __construct(
        public readonly string $clinic,
        public readonly string $subject,
        public readonly string $body,
        public readonly ?string $actionLabel = null,
        public readonly ?string $actionUrl = null,
        public readonly ?Appointment $appointment = null,
        public readonly bool $withOptOut = false,
        public readonly MessagePrivacy $privacy = MessagePrivacy::Discreet,
    ) {}

    /**
     * The same, to a guardian of a client under 18: "For Maya: You have an appointment…". The words stay
     * the client's; who they're about leads, by the name the client goes by.
     */
    public function forGuardianOf(string $name): self
    {
        return new self(
            clinic: $this->clinic, subject: "For {$name}: {$this->subject}", body: "For {$name}: {$this->body}",
            actionLabel: $this->actionLabel, actionUrl: $this->actionUrl, appointment: $this->appointment, withOptOut: $this->withOptOut, privacy: $this->privacy,
        );
    }

    /** As a text: "Clinic: … Confirm or cancel: https://… Reply STOP to opt out." */
    public function text(): string
    {
        return trim("{$this->clinic}: {$this->body}".($this->actionUrl ? " {$this->actionLabel}: {$this->actionUrl}" : '').($this->withOptOut ? ' Reply STOP to opt out.' : ''));
    }

    /** The words on their own, as an email writes them (a text puts them after the clinic's name). */
    public function sentence(): string
    {
        return ucfirst($this->body);
    }

    /** What the client's file keeps of an email: its words and link (the subject and calendar follow from them). */
    public function kept(): string
    {
        return trim("{$this->subject}\n\n{$this->sentence()}".($this->actionUrl ? "\n{$this->actionLabel}: {$this->actionUrl}" : ''));
    }

    /** An email kept to send later (after the quiet hours), as it was written: its first line is its subject. */
    public static function fromKept(PatientMessage $message): self
    {
        [$subject, $rest] = array_pad(explode("\n\n", $message->body, 2), 2, '');
        $lines = explode("\n", $rest);
        $action = count($lines) > 1 && preg_match('/^(.+?): (https?:\/\/\S+)$/', (string) end($lines), $link) ? $link : null;

        return new self(
            clinic: OrganizationSettings::for($message->organization_id)->messageName(),
            subject: $subject,
            body: trim(implode("\n", $action ? array_slice($lines, 0, -1) : $lines)),
            actionLabel: $action[1] ?? null,
            actionUrl: $action[2] ?? null,
            appointment: $message->appointment,
            privacy: $message->patient->messagePrivacy(),
        );
    }
}
