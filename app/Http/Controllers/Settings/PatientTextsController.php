<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Settings\SaveSettings;
use App\Enums\MessageKind;
use App\Enums\MessagePrivacy;
use App\Enums\TextKeyword;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdatePatientTextsRequest;
use App\Models\AgentEscalationRule;
use App\Models\ClinicSettings;
use App\Models\Organization;
use App\Services\Pulse\PulseModel;
use App\Support\Messaging\MessageWords;
use Illuminate\Http\RedirectResponse;
use Inertia\Response;

/** Settings → Patient texts: what messages say (and in whose name), when reminders go out, when the clinic texts on its own, and how it answers a patient's text. */
class PatientTextsController extends Controller
{
    use RendersSettingsPage;

    public function show(): Response
    {
        return $this->settingsPage('settings/Texts', ClinicSettings::current(), UpdatePatientTextsRequest::FIELDS, ['message_privacy' => 'What messages say', 'message_name' => 'Name messages start with', 'reminder_hours' => 'Reminder before each visit (hours)', 'texts_from' => 'Texts on its own from', 'texts_until' => 'Texts on its own until', 'pulse_answers_texts' => 'Pulse answers texts', 'text_reply' => 'Reply to a :person\'s text'], [
            'clinic' => Organization::current()->name,
            // each level as a client would read it, from the words the messages are made of
            'privacyLevels' => collect(MessagePrivacy::cases())->map(fn (MessagePrivacy $level) => [
                'value' => $level->value, 'label' => $level->label(), 'description' => $level->description(),
                'booked' => MessageWords::sample(MessageKind::Booked, $level, MessageWords::for(MessageKind::Booked, tenant_id()), ClinicSettings::current()->messageName()),
                'reminder' => MessageWords::sample(MessageKind::Reminder, $level, MessageWords::for(MessageKind::Reminder, tenant_id()), ClinicSettings::current()->messageName()),
            ]),
            'suggestedReply' => ClinicSettings::DEFAULT_TEXT_REPLY,
            'pulseNotReady' => self::pulseNotReady(),
            'pulseNeedsRules' => ! AgentEscalationRule::crisisRulesApproved(),
            'keywords' => collect(TextKeyword::cases())->mapWithKeys(fn (TextKeyword $keyword) => [$keyword->value => $keyword->words()[0]]),
        ]);
    }

    public function update(UpdatePatientTextsRequest $request, SaveSettings $save): RedirectResponse
    {
        $save->handle(ClinicSettings::current(), $request->values(), $request->input('version'));

        return back()->with('success', 'Saved. Visits booked from now on get reminders this way.');
    }

    /** Why Pulse can't answer texts yet (the first thing missing), or null when it can. */
    public static function pulseNotReady(): ?string
    {
        return match (true) {
            ! app(PulseModel::class)->isConfigured() => "Pulse's model isn't connected yet (ANTHROPIC_API_KEY).",
            ! AgentEscalationRule::crisisRulesApproved() => 'A clinician must approve every crisis rule first (Pulse safety).',
            default => null,
        };
    }
}
