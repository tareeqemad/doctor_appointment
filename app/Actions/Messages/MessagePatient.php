<?php

namespace App\Actions\Messages;

use App\Enums\Channel;
use App\Models\Patient;
use App\Models\PatientMessage;
use App\Support\Messaging\PatientNotice;

/**
 * Tells a client something the way that reaches them: a text to the number they allow texts on, else
 * an email to the address they agreed to (or the email when they prefer it), else nothing; and when it
 * had to reach them (a decline, a cancellation), a person calls instead (CallInstead). Each kept in
 * their file. Everything the clinic tells a client about their sessions and forms goes through here.
 */
class MessagePatient
{
    public function __construct(private TextPatient $textPatient, private EmailPatient $emailPatient, private CallInstead $callInstead) {}

    public function handle(Patient $patient, PatientNotice $notice, bool $politely = false, bool $mustReach = false, ?string $timezone = null): ?PatientMessage
    {
        $patient->load('phones', 'emails');   // as they are now, read once for the choice, the message and its sending
        $channel = self::channelFor($patient);
        if ($channel === Channel::Sms) {
            return $this->textPatient->handle($patient, $notice->text(), politely: $politely, mustReach: $mustReach, timezone: $timezone, about: $notice->appointment);
        }
        if ($channel === Channel::Email) {
            return $this->emailPatient->handle($patient, $notice, $politely, $mustReach, $timezone);
        }
        if ($mustReach) {
            $this->callInstead->handle($patient, $notice->text(), 'no number that takes texts, and no email they agreed to');
        }

        return null;
    }

    /** How the clinic's messages reach this client: texts, email, or (neither allowed) not at all. */
    public static function channelFor(Patient $patient): ?Channel
    {
        $texts = $patient->reachablePhone() !== null;
        $emails = $patient->emailableAddress() !== null;

        return match (true) {
            $emails && (! $texts || $patient->preferred_contact_channel === Channel::Email) => Channel::Email,
            $texts => Channel::Sms,
            default => null,
        };
    }
}
