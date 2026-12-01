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

    public function __construct(private TextPatient $textPatient) {}

    public function handle(Appointment $appointment, string $kind): ?PatientMessage
    {
        $appointment->loadMissing('patient', 'provider', 'location');
        $clinic = Organization::findOrFail($appointment->organization_id);
        $when = $appointment->starts_at->setTimezone($appointment->location->timezone)->format('D, M j \a\t g:i A');
        $with = "{$appointment->provider->first_name} {$appointment->provider->last_name}";

        if ($kind === self::DECLINED) {
            return $this->textPatient->handle($appointment->patient, "{$clinic->name}: we're sorry, we couldn't confirm your request for {$when}. Please call us to find another time.");
        }
        if ($kind === self::MOVE_DECLINED) {
            return $this->textPatient->handle($appointment->patient, "{$clinic->name}: we couldn't move your visit, so your time stays {$when} with {$with}. Call us if that doesn't work.");
        }
        if ($kind === self::WITHDRAWN) {
            return $this->textPatient->handle($appointment->patient, "{$clinic->name}: we're sorry, we have to cancel your visit {$when}. Please call us to find another time.");
        }

        if ($appointment->status === AppointmentStatus::Requested) {
            return $this->textPatient->handle($appointment->patient, "{$clinic->name}: we got your request for {$when} with {$with}. We'll text you once it's confirmed. Reply STOP to opt out.");
        }

        $link = $this->link($appointment);
        $video = $appointment->visit_mode === VisitMode::Telehealth && $appointment->provider->telehealth_url ? " Video room: {$appointment->provider->telehealth_url}" : '';

        return $this->textPatient->handle($appointment->patient, match ($kind) {
            self::BOOKED => "{$clinic->name}: you're booked for {$when} with {$with}. Confirm or cancel: {$link} Reply STOP to opt out.",
            self::REMINDER => "{$clinic->name}: reminder of your visit {$when} with {$with}.{$video} Confirm or cancel: {$link}",
        });
    }

    /** A new link for this visit; only its hash is stored. */
    private function link(Appointment $appointment): string
    {
        $token = Str::random(40);

        PatientAccessToken::create([
            'organization_id' => $appointment->organization_id,
            'token_hash' => hash('sha256', $token),
            'purpose' => TokenPurpose::AppointmentAction,
            'patient_id' => $appointment->patient_id,
            'appointment_id' => $appointment->id,
            'scopes' => ['confirm', 'cancel'],
            'created_by_type' => Actor::System,
            'expires_at' => $appointment->starts_at,
        ]);

        return route('visit-link.show', $token);
    }
}
