<?php

namespace App\Actions\Appointments;

use App\Actions\Messages\TextPatient;
use App\Enums\Actor;
use App\Enums\AppointmentStatus;
use App\Enums\TokenPurpose;
use App\Enums\VisitMode;
use App\Models\Appointment;
use App\Models\Organization;
use App\Models\PatientAccessToken;
use App\Models\PatientMessage;
use Illuminate\Support\Str;

/**
 * The texts a patient gets about a visit: when it is booked and before it. Each carries a private
 * link (valid until the visit starts) to confirm or cancel; the link holds no patient data. The words
 * are the minimum: clinic, day, time, provider.
 */
class TextAboutAppointment
{
    public const BOOKED = 'booked';

    public const REMINDER = 'reminder';

    public const DECLINED = 'declined';

    public const WITHDRAWN = 'withdrawn';

    /** A move that needed approval and was turned down: the visit it would have replaced stands. */
    public const MOVE_DECLINED = 'move_declined';

    /** Answers that change what the patient expects: if a text can't carry them, a person calls. */
    private const MUST_REACH = [self::DECLINED, self::MOVE_DECLINED, self::WITHDRAWN];

    public function __construct(private TextPatient $textPatient) {}

    /**
     * `$politely`: the clinic sends it on its own (a reminder, an answer by its rules), so it waits
     * for the texting hours. The answers that change what the patient expects (declined, cancelled,
     * not moved, a request now confirmed) must reach them: if they can't, a person calls (TextPatient).
     */
    public function handle(Appointment $appointment, string $kind, bool $politely = false): ?PatientMessage
    {
        $appointment->loadMissing('patient', 'provider', 'location');
        $clinic = Organization::findOrFail($appointment->organization_id);
        $when = $appointment->starts_at->setTimezone($appointment->location->timezone)->format('D, M j \a\t g:i A');
        $with = "{$appointment->provider->first_name} {$appointment->provider->last_name}";
        $video = $appointment->visit_mode === VisitMode::Telehealth && $appointment->provider->telehealth_url ? " Video room: {$appointment->provider->telehealth_url}" : '';
        $answersARequest = $kind === self::BOOKED && $appointment->approved_at !== null;

        $body = match (true) {
            $kind === self::DECLINED => "{$clinic->name}: we're sorry, we couldn't confirm your request for {$when}. Please call us to find another time.",
            $kind === self::MOVE_DECLINED => "{$clinic->name}: we couldn't move your visit, so your time stays {$when} with {$with}. Call us if that doesn't work.",
            $kind === self::WITHDRAWN => "{$clinic->name}: we're sorry, we have to cancel your visit {$when}. Please call us to find another time.",
            $appointment->status === AppointmentStatus::Requested => "{$clinic->name}: we got your request for {$when} with {$with}. We'll text you once it's confirmed. See or withdraw it: {$this->link($appointment)} Reply STOP to opt out.",
            $kind === self::BOOKED => "{$clinic->name}: you're booked for {$when} with {$with}. Confirm or cancel: {$this->link($appointment)} Reply STOP to opt out.",
            $kind === self::REMINDER => "{$clinic->name}: reminder of your visit {$when} with {$with}.{$video} Confirm or cancel: {$this->link($appointment)}",
        };

        return $this->textPatient->handle($appointment->patient, $body, politely: $politely, mustReach: in_array($kind, self::MUST_REACH, true) || $answersARequest, timezone: $appointment->location->timezone);
    }

    /** A new link for this visit (see it, confirm, cancel, move); only its hash is stored. */
    public function link(Appointment $appointment): string
    {
        $token = Str::random(40);

        PatientAccessToken::create([
            'organization_id' => $appointment->organization_id,
            'token_hash' => hash('sha256', $token),
            'purpose' => TokenPurpose::AppointmentAction,
            'patient_id' => $appointment->patient_id,
            'appointment_id' => $appointment->id,
            'scopes' => ['confirm', 'cancel', 'move'],
            'created_by_type' => Actor::System,
            'expires_at' => $appointment->starts_at,
        ]);

        return route('visit-link.show', $token);
    }
}
