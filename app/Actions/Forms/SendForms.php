<?php

namespace App\Actions\Forms;

use App\Actions\Messages\TextPatient;
use App\Enums\Actor;
use App\Enums\PatientFormStatus;
use App\Enums\TokenPurpose;
use App\Models\Appointment;
use App\Models\FormTemplate;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientAccessToken;
use App\Models\PatientForm;
use App\Models\PatientMessage;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Sends forms to one person: each form waits for them once (sent again, it's the same one), at its
 * latest version, and one text carries a private link to all they still have to fill in (/f/{token}).
 * The link opens only after they give their date of birth (the forms hold health information), and
 * the text says nothing but the clinic's name.
 */
class SendForms
{
    /** How long a forms link works. */
    public const LINK_DAYS = 14;

    public function __construct(private TextPatient $textPatient) {}

    /**
     * @param  Collection<int, FormTemplate>  $templates
     * @return array{forms: Collection<int, PatientForm>, text: ?PatientMessage} text: null when they have no number that takes texts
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

        return ['forms' => $forms, 'text' => $this->text($person, $before)];
    }

    /** One text with their link, to fill in everything still open. */
    public function text(Patient $person, ?Appointment $before = null): ?PatientMessage
    {
        $clinic = Organization::findOrFail($person->organization_id);
        $when = $before ? ' before your '.clinic_words(':visit').' on '.$before->localStart()->format('D, M j') : '';

        return $this->textPatient->handle($person, "{$clinic->name}: please fill in your forms{$when}: {$this->link($person)} Reply STOP to opt out.");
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
