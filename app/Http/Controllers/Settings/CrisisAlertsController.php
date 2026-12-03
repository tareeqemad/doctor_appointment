<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Settings\SaveSettings;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateCrisisAlertsRequest;
use App\Models\Organization;
use App\Models\OrganizationSettings;
use App\Services\Sms\TextingUnavailable;
use App\Services\SmsService;
use App\Support\BlindIndex;
use App\Support\Settings\TestCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Response;

/**
 * Settings → Crisis alerts: the clinician's mobile texted at once when Pulse takes a crisis call.
 * A new number is saved only after a test text reached it (its code typed back), because a wrong
 * number fails silently on the one day it matters.
 */
class CrisisAlertsController extends Controller
{
    use RendersSettingsPage;

    public function show(): Response
    {
        return $this->settingsPage('settings/CrisisAlerts', OrganizationSettings::current(), UpdateCrisisAlertsRequest::FIELDS, ['urgent_alert_phone' => 'Alert phone']);
    }

    /** Text a code to the number, to prove it reaches the right phone before it is saved. */
    public function test(Request $request, SmsService $sms): RedirectResponse
    {
        $input = $request->validate(['urgent_alert_phone' => ['required', 'string']]);
        $phone = BlindIndex::normalizePhone($input['urgent_alert_phone']);
        if (! preg_match('/^\+1\d{10}$/', $phone)) {
            throw ValidationException::withMessages(['urgent_alert_phone' => 'Enter a 10-digit US mobile number.']);
        }
        $code = TestCode::issue($request, 'crisis-alert', $phone, 'urgent_alert_phone');
        try {
            $sms->send(tenant_id(), $phone, Organization::current()->name.": test of Vistora crisis alerts. Your code is {$code}. In a crisis, this phone gets the number to call back.");
        } catch (TextingUnavailable) {
            throw ValidationException::withMessages(['urgent_alert_phone' => 'Turn texting on first (Settings → Texting): alerts go from your own number.']);
        }

        return back()->with('success', 'Test text sent to '.phone_format($phone).'. Type the code it shows.');
    }

    public function update(UpdateCrisisAlertsRequest $request, SaveSettings $save): RedirectResponse
    {
        $settings = OrganizationSettings::current();
        $phone = $request->values()['urgent_alert_phone'];

        if ($phone !== null && $phone !== $settings->urgent_alert_phone) {
            if (! TestCode::proves($request, 'crisis-alert', $request->input('code'), $phone)) {
                throw ValidationException::withMessages(['code' => 'Send a test text to this number and type the code it shows.']);
            }
        }

        $save->handle($settings, $request->values(), $request->input('version'));
        TestCode::forget($request, 'crisis-alert');

        return back()->with($phone ? 'success' : 'warning', $phone ? 'Crisis alerts go to '.phone_format($phone).'.' : 'No one is texted in a crisis now. Pulse will not take live calls until someone is.');
    }
}
