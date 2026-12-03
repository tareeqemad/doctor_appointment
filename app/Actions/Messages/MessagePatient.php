<?php

namespace App\Actions\Messages;

use App\Enums\Channel;
use App\Models\Patient;
use App\Models\PatientContact;
use App\Models\PatientMessage;
use App\Services\SmsService;
use App\Support\Messaging\PatientNotice;

/**
 * Tells a client something the way that reaches them: a text to the number they allow texts on, else
 * an email to the address they agreed to (or the email when they prefer it), else nothing; and when it
 * had to reach them (a decline, a cancellation), a person calls instead (CallInstead). Each kept in
 * their file. Everything the clinic tells a client about their sessions and forms goes through here.
 *
 * A client under 18 is told through their guardians, them, or both (Patient::minorMessages): each
 * guardian the way they agreed to (a text, else an email), with who it's about leading the words.
 */
class MessagePatient
{
    public function __construct(private TextPatient $textPatient, private EmailPatient $emailPatient, private CallInstead $callInstead) {}

    /** @return ?PatientMessage the client's own message, else the first guardian's; null: nobody it should go to could be reached */
    public function handle(Patient $patient, PatientNotice $notice, bool $politely = false, bool $mustReach = false, ?string $timezone = null): ?PatientMessage
    {
        $patient->load('phones', 'emails');   // as they are now, read once for the choice, the message and its sending
        $who = $patient->messagesGoTo();
        $sent = collect();

        if ($who === null || $who->reachesClient()) {
            $sent->push(match (self::channelFor($patient)) {
                Channel::Sms => $this->textPatient->handle($patient, $notice->text(), politely: $politely, mustReach: $mustReach, timezone: $timezone, about: $notice->appointment),
                Channel::Email => $this->emailPatient->handle($patient, $notice, $politely, $mustReach, $timezone),
                default => null,
            });
        }
        if ($who?->reachesGuardian()) {
            $forGuardian = $notice->forGuardianOf($patient->preferred_name ?: $patient->first_name);
            foreach ($patient->guardians()->get() as $guardian) {
                $sent->push(match (self::channelForGuardian($guardian, $patient->organization_id)) {
                    Channel::Sms => $this->textPatient->handle($patient, $forGuardian->text(), politely: $politely, mustReach: $mustReach, timezone: $timezone, about: $notice->appointment, to: $guardian),
                    Channel::Email => $this->emailPatient->handle($patient, $forGuardian, $politely, $mustReach, $timezone, to: $guardian),
                    default => null,
                });
            }
        }

        $reached = $sent->filter();
        if ($reached->isEmpty() && $mustReach) {
            $this->callInstead->handle($patient, $notice->text(), $who?->reachesGuardian() ? 'no guardian who takes texts or emails' : 'no number that takes texts, and no email they agreed to');
        }

        return $reached->first();
    }

    /**
     * How a message sent now would reach them, as handle() sends it: the client's own channel, else the
     * first guardian's that works (under 18); null when nothing would.
     *
     * @return array{channel: Channel, guardian: bool}|null
     */
    public static function reaches(Patient $patient): ?array
    {
        $who = $patient->messagesGoTo();
        if (($who === null || $who->reachesClient()) && ($channel = self::channelFor($patient))) {
            return ['channel' => $channel, 'guardian' => false];
        }
        if ($who?->reachesGuardian()) {
            foreach ($patient->guardians()->get() as $guardian) {
                if ($channel = self::channelForGuardian($guardian, $patient->organization_id)) {
                    return ['channel' => $channel, 'guardian' => true];
                }
            }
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

    /** How they reach a guardian: a text where they agreed to texts (while the clinic texts), else an email they agreed to. */
    public static function channelForGuardian(PatientContact $guardian, int $organizationId): ?Channel
    {
        return match (true) {
            $guardian->takesTexts() && SmsService::canText($organizationId) => Channel::Sms,
            $guardian->takesEmails() => Channel::Email,
            default => null,
        };
    }
}
