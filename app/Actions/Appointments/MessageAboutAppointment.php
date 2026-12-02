<?php

namespace App\Actions\Appointments;

use App\Actions\Messages\MessagePatient;
use App\Enums\Actor;
use App\Enums\AppointmentStatus;
use App\Enums\MessageKind;
use App\Enums\TokenPurpose;
use App\Enums\VisitMode;
use App\Models\Appointment;
use App\Models\ClinicSettings;
use App\Models\Patient;
use App\Models\PatientAccessToken;
use App\Models\PatientMessage;
use App\Support\Messaging\ClientTime;
use App\Support\Messaging\MessageWords;
use App\Support\Messaging\PatientNotice;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * What a session's people are told about it: booked (or moved), reminded, answered, cancelled. Each by the
 * way that reaches them (MessagePatient: a text, or an email with the session's calendar entry), each
 * with a private link of their own (valid until the session starts) to confirm or cancel; the link holds
 * no patient data. What each says is the clinic's to word (MessageWords), never more than the client's privacy allows.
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
     * What this person is told, once: a text and an email are both made from it, in the clinic's words
     * (MessageWords). Their own time, never "tomorrow" (a message can wait overnight), and their own link.
     */
    private function notice(Appointment $appointment, Patient $person, string $event): PatientNotice
    {
        $privacy = $person->messagePrivacy();
        $isContact = $person->id === $appointment->patient_id;
        $kind = self::kindOf($appointment, $event, $isContact);
        $words = MessageWords::compose($kind, MessageWords::for($kind, $appointment->organization_id), $privacy, [
            'when' => ClientTime::say($appointment->starts_at, $person, $appointment->location->timezone),   // their time, not the clinic's
            'time' => ClientTime::say($appointment->starts_at, $person, $appointment->location->timezone, 'g:i A'),
            'provider' => $appointment->provider->full_name,
            'first_name' => $person->preferred_name ?: $person->first_name,
            'video' => $appointment->visit_mode === VisitMode::Telehealth ? $appointment->provider->telehealth_url : null,
            'phone' => phone_format($appointment->location->phone),
            'visit' => clinic_words(':visit'),
            'visits' => clinic_words(':visits'),
        ]);
        $action = $kind->actionLabel($isContact);

        return new PatientNotice(
            clinic: ClinicSettings::for($appointment->organization_id)->messageName(), subject: $words['subject'], body: $words['body'],
            actionLabel: $action, actionUrl: $action ? $this->link($appointment, $person) : null,
            appointment: $appointment, withOptOut: $kind->saysHowToOptOut(), privacy: $privacy,
        );
    }

    /** Which message an event is: a request's "we got it", a move, the contact's first session, or the event's own. */
    private static function kindOf(Appointment $appointment, string $event, bool $isContact): MessageKind
    {
        return match (true) {
            $event === self::BOOKED && $appointment->status === AppointmentStatus::Requested => MessageKind::Requested,
            $event === self::BOOKED && $appointment->rescheduled_from_appointment_id !== null => MessageKind::Moved,
            $event === self::BOOKED && $isContact && $appointment->isClientsFirst() => MessageKind::FirstBooked,   // the contact's first; a partner's may not be
            $event === self::WITHDRAWN => MessageKind::Cancelled,
            default => MessageKind::from($event),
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
