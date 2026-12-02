<?php

namespace App\Actions\Appointments;

use App\Actions\Messages\MessagePatient;
use App\Enums\Actor;
use App\Enums\AppointmentStatus;
use App\Enums\MessagePrivacy;
use App\Enums\TokenPurpose;
use App\Enums\VisitMode;
use App\Models\Appointment;
use App\Models\ClinicSettings;
use App\Models\Patient;
use App\Models\PatientAccessToken;
use App\Models\PatientMessage;
use App\Support\Messaging\ClientTime;
use App\Support\Messaging\PatientNotice;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * What a session's people are told about it: booked (or moved), reminded, answered, cancelled. Each by the
 * way that reaches them (MessagePatient: a text, or an email with the session's calendar entry), each
 * with a private link of their own (valid until the session starts) to confirm or cancel; the link holds
 * no patient data. The words are the minimum: clinic, day, time, provider.
 */
class MessageAboutAppointment
{
    public const BOOKED = 'booked';

    public const REMINDER = 'reminder';

    public const DECLINED = 'declined';

    public const WITHDRAWN = 'withdrawn';

    /** A session together its contact cancelled: told to the others in it. */
    public const CALLED_OFF = 'called_off';

    /** A move that needed approval and was turned down: the visit it would have replaced stands. */
    public const MOVE_DECLINED = 'move_declined';

    /** A video session about to start: the way in. */
    public const JOIN = 'join';

    /** A request's "we got it" (a BOOKED request says this). */
    public const REQUESTED = 'requested';

    /** A move booked (a BOOKED session that replaces one says this). */
    public const MOVED = 'moved';

    /** The clinic cancelled the session (from the calendar): everyone in it is told. */
    public const CANCELLED = 'cancelled';

    /** The clinic cancelled the session and the later ones of its series. */
    public const SERIES_CANCELLED = 'series_cancelled';

    /** Answers that change what the patient expects: if a message can't carry them, a person calls. */
    private const MUST_REACH = [self::DECLINED, self::MOVE_DECLINED, self::WITHDRAWN, self::CANCELLED, self::SERIES_CANCELLED];

    public function __construct(private MessagePatient $messagePatient) {}

    /**
     * Tells each of the session's people (its contact; with a couple or family, each of them), each with
     * their own link. A request's "we got it" goes to whoever asked (the contact) alone; a session the
     * contact called off, to the others.
     *
     * `$politely`: the clinic sends it on its own (a reminder, an answer by its rules), so it waits
     * for its hours. The answers that change what the patient expects (declined, cancelled, not moved,
     * a request now confirmed) must reach the contact: if they can't, a person calls (MessagePatient).
     *
     * @return Collection<int, PatientMessage|null> keyed by patient id, the contact first: the message each got (null: no way to reach them)
     */
    public function handle(Appointment $appointment, string $kind, bool $politely = false): Collection
    {
        $appointment->loadMissing('patient', 'provider', 'location', 'attendees.patient');
        $isRequest = $appointment->status === AppointmentStatus::Requested && $kind === self::BOOKED;
        $people = match (true) {
            $isRequest => collect([$appointment->patient]),
            $kind === self::CALLED_OFF => $this->peopleOf($appointment)->reject(fn (Patient $person) => $person->id === $appointment->patient_id),
            default => $this->peopleOf($appointment),
        };

        return $people->mapWithKeys(fn (Patient $person) => [$person->id => $this->tellOne($appointment, $person, $kind, $politely)]);
    }

    /** The session's people, its contact first. */
    private function peopleOf(Appointment $appointment): Collection
    {
        return $appointment->attendees->pluck('patient')->sortByDesc(fn (Patient $person) => $person->id === $appointment->patient_id)->values();
    }

    private function tellOne(Appointment $appointment, Patient $person, string $kind, bool $politely): ?PatientMessage
    {
        $isContact = $person->id === $appointment->patient_id;
        $mustReach = $isContact && (in_array($kind, self::MUST_REACH, true) || ($kind === self::BOOKED && $appointment->approved_at !== null));

        // waiting, if it must, for the clinic's hours where they are
        return $this->messagePatient->handle($person, $this->notice($appointment, $person, $kind), politely: $politely, mustReach: $mustReach, timezone: ClientTime::zone($person, $appointment->location->timezone));
    }

    /**
     * What this person is told, once: a text and an email are both made from it (the words: wording()).
     * Their own time, never "tomorrow" (a message can wait overnight), and their own link.
     */
    private function notice(Appointment $appointment, Patient $person, string $kind): PatientNotice
    {
        $privacy = $person->messagePrivacy();
        $kind = match (true) {
            $appointment->status === AppointmentStatus::Requested && $kind === self::BOOKED => self::REQUESTED,
            $kind === self::BOOKED && $appointment->rescheduled_from_appointment_id !== null => self::MOVED,
            default => $kind,
        };
        $words = self::wording($kind, $privacy, [
            'when' => ClientTime::say($appointment->starts_at, $person, $appointment->location->timezone),   // their time, not the clinic's
            'time' => ClientTime::say($appointment->starts_at, $person, $appointment->location->timezone, 'g:i A'),
            'is_first' => $person->id === $appointment->patient_id && $appointment->isClientsFirst(),   // the contact's first; a partner's may not be
            'provider' => $appointment->provider->full_name,
            'first_name' => $person->preferred_name ?: $person->first_name,
            'video' => $appointment->visit_mode === VisitMode::Telehealth ? $appointment->provider->telehealth_url : null,
            'phone' => phone_format($appointment->location->phone),
            'is_contact' => $person->id === $appointment->patient_id,
        ]);

        return new PatientNotice(
            clinic: ClinicSettings::for($appointment->organization_id)->messageName(), subject: $words['subject'], body: $words['body'],
            actionLabel: $words['action'], actionUrl: $words['action'] ? $this->link($appointment, $person) : null,
            appointment: $appointment, withOptOut: $words['opt_out'], privacy: $privacy,
        );
    }

    /**
     * The words of each message, at each MessagePrivacy: written for someone in therapy reading it anywhere.
     * Discreet says the day, the time and nothing to read into ("appointment", no one's name); all of them
     * are calm, never make them feel at fault, and give an easy next step (the link to change it, the
     * clinic's number where only a call will do). The same words make the messages and the examples in
     * Settings.
     *
     * @param  array{when: string, time: string, is_first: bool, provider: string, first_name: string, video: ?string, phone: ?string, is_contact: bool}  $facts
     * @return array{subject: string, body: string, action: ?string, opt_out: bool}
     */
    public static function wording(string $kind, MessagePrivacy $privacy, array $facts): array
    {
        ['when' => $when] = $facts;
        [$visit, $visits] = $privacy === MessagePrivacy::Discreet ? ['appointment', 'appointments'] : [clinic_words(':visit'), clinic_words(':visits')];
        $aVisit = (preg_match('/^[aeiou]/i', $visit) ? 'an ' : 'a ').$visit;
        $with = $privacy->namesProvider() ? " with {$facts['provider']}" : '';
        $video = $privacy === MessagePrivacy::Detailed && $facts['video'] ? " Video: {$facts['video']}" : '';
        $call = $facts['phone'] ? "call us at {$facts['phone']}" : 'call us';
        // the contact may change or cancel it; a partner or family member confirms they're coming
        $act = fn (string $contactSays) => $facts['is_contact'] ? $contactSays : 'Confirm';

        [$subject, $body, $action, $optOut] = match ($kind) {
            self::DECLINED => ['About your request', "we couldn't confirm the time you asked for ({$when}). Please {$call} and we'll find another.", null, false],
            self::MOVE_DECLINED => ["Your {$visit} stays as it was", "we couldn't change your {$visit}, so it stays {$when}{$with}. If that doesn't work, {$call}.", null, false],
            self::CALLED_OFF => ["{$visit} cancelled", "your {$visit} {$when}{$with} is cancelled. If you have questions, {$call}.", null, false],
            self::WITHDRAWN, self::CANCELLED => ["{$visit} cancelled", "we're sorry, we need to cancel your {$visit} {$when}{$with}. Please {$call} and we'll find a new time.", null, false],
            self::SERIES_CANCELLED => ["{$visits} cancelled", "we're sorry, we need to cancel your {$visits} from {$when} on{$with}. Please {$call} and we'll plan what's next.", null, false],
            self::REQUESTED => ['Your request', "we got your request for {$when}{$with}. We'll confirm it soon.", 'See or withdraw it', true],
            self::MOVED => ["{$visit} changed", "your {$visit}{$with} is now {$when}.{$video}", $act('Details or changes'), true],
            self::BOOKED => $facts['is_first']
                ? ["Your first {$visit}", "you have your first {$visit} {$when}{$with}. Your link has what to expect.{$video}", $act('Details or changes'), true]
                : ["{$visit} booked", "you have {$aVisit} {$when}{$with}.{$video}", $act('Details or changes'), true],
            self::JOIN => ['Starting soon', "your {$visit}{$with} starts at {$facts['time']}. Join from your link when you're ready.{$video}", 'Join', false],
            self::REMINDER => ["Reminder: {$when}", "a reminder of your {$visit} {$when}{$with}.{$video}", $act('Confirm or change'), false],
        };
        $hi = $privacy === MessagePrivacy::Detailed ? "Hi {$facts['first_name']}, " : '';

        return ['subject' => ucfirst($subject), 'body' => $hi === '' ? ucfirst($body) : $hi.$body, 'action' => $action, 'opt_out' => $optOut];
    }

    /** A message as a client would get it by text, with made-up facts: the examples in Settings. */
    public static function example(string $kind, MessagePrivacy $privacy, ClinicSettings $settings): string
    {
        $words = self::wording($kind, $privacy, ['when' => 'Tue, Mar 2 at 9:00 AM', 'time' => '9:00 AM', 'is_first' => false, 'provider' => 'Dana Hart', 'first_name' => 'Jordan', 'video' => 'https://zoom.us/j/123', 'phone' => '(801) 555-0100', 'is_contact' => true]);

        return (new PatientNotice(clinic: $settings->messageName(), subject: $words['subject'], body: $words['body'], actionLabel: $words['action'], actionUrl: $words['action'] ? '[link]' : null, withOptOut: $words['opt_out']))->text();
    }

    /**
     * A new link for this visit, for one of its people (the contact by default): the contact may confirm,
     * cancel or move it; anyone else with them, confirm. Only its hash is stored.
     */
    public function link(Appointment $appointment, ?Patient $for = null): string
    {
        $token = Str::random(40);
        $for ??= $appointment->patient;

        PatientAccessToken::create([
            'organization_id' => $appointment->organization_id,
            'token_hash' => hash('sha256', $token),
            'purpose' => TokenPurpose::AppointmentAction,
            'patient_id' => $for->id,
            'appointment_id' => $appointment->id,
            'scopes' => $for->id === $appointment->patient_id ? ['confirm', 'cancel', 'move'] : ['confirm'],
            'created_by_type' => Actor::System,
            'expires_at' => $appointment->starts_at,
        ]);

        return route('visit-link.show', $token);
    }
}
