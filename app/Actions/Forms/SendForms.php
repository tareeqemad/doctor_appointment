<?php

namespace App\Actions\Forms;

use App\Actions\Messages\MessagePatient;
use App\Enums\Actor;
use App\Enums\MessagePrivacy;
use App\Enums\PatientFormStatus;
use App\Enums\TokenPurpose;
use App\Models\Appointment;
use App\Models\FormTemplate;
use App\Models\OrganizationSettings;
use App\Models\Patient;
use App\Models\PatientAccessToken;
use App\Models\PatientForm;
use App\Models\PatientMessage;
use App\Support\Messaging\ClientTime;
use App\Support\Messaging\PatientNotice;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Sends forms to one person: each form waits for them once (sent again, it's the same one), at its
 * latest version, and one message (a text, or an email for someone who agreed to them) carries a private
 * link to all they still have to fill in (/f/{token}). The link opens only after they give their date of
 * birth (the forms hold health information), and the message says nothing but the clinic's name.
 */
class SendForms
{
    /** How long a forms link works. */
    public const LINK_DAYS = 14;

    public function __construct(private MessagePatient $messagePatient) {}

    /**
     * @param  Collection<int, FormTemplate>  $templates
     * @return array{forms: Collection<int, PatientForm>, message: ?PatientMessage} message: null when no text or email reaches them
     */
    public function handle(Patient $person, Collection $templates, ?Appointment $before = null): array
    {
        $forms = DB::transaction(fn () => $templates->map(fn (FormTemplate $template) => PatientForm::query()
            ->where('patient_id', $person->id)->where('form_template_id', $template->id)->open()->lockForUpdate()->first()
            ?? PatientForm::create([
                'patient_id' => $person->id,
                'appointment_id' => $before?->id,
                'form_template_id' => $template->id,
                'form_template_version_id' => $template->latestVersion->id,
                'status' => PatientFormStatus::Sent,
            ])));

        return ['forms' => $forms, 'message' => $this->tell($person, $before)];
    }

    /** One message with their link, to fill in everything still open: a text, or an email for someone who agreed to them. */
    public function tell(Patient $person, ?Appointment $before = null): ?PatientMessage
    {
        $privacy = $person->messagePrivacy();
        $visit = $privacy === MessagePrivacy::Discreet ? 'appointment' : clinic_words(':visit');   // discreet: whatever the clinic calls it
        $when = $before ? " before your {$visit} on ".ClientTime::say($before->starts_at, $person, $before->location->timezone, 'D, M j') : '';

        return $this->messagePatient->handle($person, new PatientNotice(
            clinic: OrganizationSettings::for($person->organization_id)->messageName(),
            subject: 'Forms to fill in',
            body: "You have forms to fill in{$when}.",
            actionLabel: 'Fill them in',
            actionUrl: $this->link($person),
            withOptOut: true,
            privacy: $privacy,
        ));
    }

    /** A new link to their forms; only its hash is stored. */
    public function link(Patient $person): string
    {
        $token = Str::random(40);

        PatientAccessToken::create([
            'organization_id' => $person->organization_id,
            'token_hash' => hash('sha256', $token),
            'purpose' => TokenPurpose::Intake,
            'patient_id' => $person->id,
            'scopes' => ['forms'],
            'is_step_up_required' => true,
            'created_by_type' => auth()->check() ? Actor::Staff : Actor::System,
            'expires_at' => now()->addDays(self::LINK_DAYS),
        ]);

        return route('forms-link.show', $token);
    }
}
