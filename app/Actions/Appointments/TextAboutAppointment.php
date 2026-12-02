<?php

namespace App\Actions\Appointments;

use App\Actions\Messages\TextPatient;
use App\Enums\Actor;
use App\Enums\AppointmentStatus;
use App\Enums\TokenPurpose;
use App\Enums\VisitMode;
use App\Models\Appointment;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientAccessToken;
use App\Models\PatientMessage;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The texts a session's people get about it: when it is booked and before it. Each carries a private
 * link of their own (valid until the session starts) to confirm or cancel; the link holds no patient data.
 * The words are the minimum: clinic, day, time, provider.
 */
class TextAboutAppointment
{
    public const BOOKED = 'booked';

    public const REMINDER = 'reminder';

    public const DECLINED = 'declined';

    public const WITHDRAWN = 'withdrawn';

    /** A session together its contact cancelled: told to the others in it. */
    public const CALLED_OFF = 'called_off';

    /** A move that needed approval and was turned down: the visit it would have replaced stands. */
    public const MOVE_DECLINED = 'move_declined';

    /** Answers that change what the patient expects: if a text can't carry them, a person calls. */
    private const MUST_REACH = [self::DECLINED, self::MOVE_DECLINED, self::WITHDRAWN];

    public function __construct(private TextPatient $textPatient) {}

    /**
     * Texts each of the session's people (its contact; with a couple or family, each of them), each with
     * their own link. A request's "we got it" goes to whoever asked (the contact) alone; a session the
     * contact called off, to the others.
     *
     * `$politely`: the clinic sends it on its own (a reminder, an answer by its rules), so it waits
     * for the texting hours. The answers that change what the patient expects (declined, cancelled,
     * not moved, a request now confirmed) must reach the contact: if they can't, a person calls (TextPatient).
     *
     * @return Collection<int, PatientMessage|null> keyed by patient id, the contact first: the text each got (null: no number that takes texts)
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

        return $people->mapWithKeys(fn (Patient $person) => [$person->id => $this->textOne($appointment, $person, $kind, $politely)]);
    }

    /** The session's people, its contact first. */
    private function peopleOf(Appointment $appointment): Collection
    {
        return $appointment->attendees->pluck('patient')->sortByDesc(fn (Patient $person) => $person->id === $appointment->patient_id)->values();
    }

    private function textOne(Appointment $appointment, Patient $person, string $kind, bool $politely): ?PatientMessage
    {
        $clinic = Organization::findOrFail($appointment->organization_id);
        $when = $appointment->localStart()->format('D, M j \a\t g:i A');
        $with = $appointment->provider->full_name;
        $video = $appointment->visit_mode === VisitMode::Telehealth && $appointment->provider->telehealth_url ? " Video room: {$appointment->provider->telehealth_url}" : '';
        $isContact = $person->id === $appointment->patient_id;
        $answersARequest = $kind === self::BOOKED && $appointment->approved_at !== null;
        // the contact confirms, cancels or moves; a partner or family member confirms they're coming
        $act = fn () => ($isContact ? 'Confirm or cancel: ' : 'Confirm: ').$this->link($appointment, $person);

        $body = match (true) {
            $kind === self::DECLINED => "{$clinic->name}: we're sorry, we couldn't confirm your request for {$when}. Please call us to find another time.",
            $kind === self::MOVE_DECLINED => clinic_words("{$clinic->name}: we couldn't move your :visit, so your time stays {$when} with {$with}. Call us if that doesn't work."),
            $kind === self::CALLED_OFF => clinic_words("{$clinic->name}: your :visit {$when} with {$with} is cancelled. Call us to find another time."),
            $kind === self::WITHDRAWN => clinic_words("{$clinic->name}: we're sorry, we have to cancel your :visit {$when}. Please call us to find another time."),
            $appointment->status === AppointmentStatus::Requested => "{$clinic->name}: we got your request for {$when} with {$with}. We'll text you once it's confirmed. See or withdraw it: {$this->link($appointment, $person)} Reply STOP to opt out.",
            $kind === self::BOOKED => "{$clinic->name}: you're booked for {$when} with {$with}. {$act()} Reply STOP to opt out.",
            $kind === self::REMINDER => clinic_words("{$clinic->name}: reminder of your :visit {$when} with {$with}.{$video} {$act()}"),
        };

        $mustReach = $isContact && (in_array($kind, self::MUST_REACH, true) || $answersARequest);

        return $this->textPatient->handle($person, $body, politely: $politely, mustReach: $mustReach, timezone: $appointment->location->timezone);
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
