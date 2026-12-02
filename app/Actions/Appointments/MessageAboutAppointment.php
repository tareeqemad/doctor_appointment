<?php

namespace App\Actions\Appointments;

use App\Actions\Messages\MessagePatient;
use App\Enums\Actor;
use App\Enums\AppointmentStatus;
use App\Enums\TokenPurpose;
use App\Enums\VisitMode;
use App\Models\Appointment;
use App\Models\Organization;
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

    /** What this person is told, once: a text and an email are both made from it. */
    private function notice(Appointment $appointment, Patient $person, string $kind): PatientNotice
    {
        $clinic = Organization::findOrFail($appointment->organization_id)->name;
        $when = ClientTime::say($appointment->starts_at, $person, $appointment->location->timezone);   // their time, not the clinic's
        $with = $appointment->provider->full_name;
        $video = $appointment->visit_mode === VisitMode::Telehealth && $appointment->provider->telehealth_url ? " Video room: {$appointment->provider->telehealth_url}" : '';
        // the contact confirms, cancels or moves; a partner or family member confirms they're coming
        $act = fn () => [$person->id === $appointment->patient_id ? 'Confirm or cancel' : 'Confirm', $this->link($appointment, $person)];
        $say = fn (string $subject, string $body, ?array $action = null, bool $optOut = false) => new PatientNotice(
            clinic: $clinic, subject: clinic_words($subject), body: clinic_words($body), actionLabel: $action[0] ?? null, actionUrl: $action[1] ?? null, appointment: $appointment, withOptOut: $optOut,
        );

        return match (true) {
            $kind === self::DECLINED => $say('About your request', "we're sorry, we couldn't confirm your request for {$when}. Please call us to find another time."),
            $kind === self::MOVE_DECLINED => $say('Your :visit stays as it was', "we couldn't move your :visit, so your time stays {$when} with {$with}. Call us if that doesn't work."),
            $kind === self::CALLED_OFF => $say(':Visit cancelled', "your :visit {$when} with {$with} is cancelled. Call us to find another time."),
            $kind === self::WITHDRAWN, $kind === self::CANCELLED => $say(':Visit cancelled', "we're sorry, we have to cancel your :visit {$when} with {$with}. Please call us to find another time."),
            $kind === self::SERIES_CANCELLED => $say(':Visits cancelled', "we're sorry, we have to cancel your :visit {$when} with {$with}, and the ones after it in the series. Please call us to plan what's next."),
            $appointment->status === AppointmentStatus::Requested => $say('We got your request', "we got your request for {$when} with {$with}. We'll let you know once it's confirmed.", ['See or withdraw it', $this->link($appointment, $person)], optOut: true),
            $kind === self::BOOKED && $appointment->rescheduled_from_appointment_id !== null => $say('Your :visit moved', "your :visit moved to {$when} with {$with}.", $act(), optOut: true),
            $kind === self::BOOKED => $say("You're booked", "you're booked for {$when} with {$with}.", $act(), optOut: true),
            $kind === self::REMINDER => $say("Reminder: {$when}", "reminder of your :visit {$when} with {$with}.{$video}", $act()),
        };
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
