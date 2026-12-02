<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Settings\SaveSettings;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateCrisisAlertsRequest;
use App\Models\ClinicMessagingAccount;
use App\Models\ClinicSettings;
use App\Models\Organization;
use App\Services\SmsService;
use App\Support\BlindIndex;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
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

    /** Where the pending test lives (the code's hash, never the code). */
    private const SESSION_KEY = 'settings.crisis_alert_test';

    public const TEST_VALID_MINUTES = 10;

    public const TESTS_PER_HOUR = 5;

    public function show(): Response
    {
        return $this->settingsPage('settings/CrisisAlerts', ClinicSettings::current(), UpdateCrisisAlertsRequest::FIELDS, ['urgent_alert_phone' => 'Alert phone']);
    }

    /** Text a code to the number, to prove it reaches the right phone before it is saved. */
    public function test(Request $request, SmsService $sms): RedirectResponse
    {
        $input = $request->validate(['urgent_alert_phone' => ['required', 'string']]);
        $phone = BlindIndex::normalizePhone($input['urgent_alert_phone']);
        if (! preg_match('/^\+1\d{10}$/', $phone)) {
            throw ValidationException::withMessages(['urgent_alert_phone' => 'Enter a 10-digit US mobile number.']);
        }
        if (! ClinicMessagingAccount::canText(tenant_id())) {
            throw ValidationException::withMessages(['urgent_alert_phone' => 'Turn texting on first (Settings → Texting): alerts go from your own number.']);
        }
        if (RateLimiter::tooManyAttempts($limit = 'crisis-alert-test:'.tenant_id(), self::TESTS_PER_HOUR)) {
            throw ValidationException::withMessages(['urgent_alert_phone' => 'Too many test texts. Try again in an hour.']);
        }
        RateLimiter::hit($limit, 3600);

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $request->session()->put(self::SESSION_KEY, ['phone' => $phone, 'hash' => hash_hmac('sha256', $code, (string) config('app.key')), 'expires_at' => now()->addMinutes(self::TEST_VALID_MINUTES)->timestamp]);
        $sms->send($phone, Organization::current()->name.": test of Vistora crisis alerts. Your code is {$code}. In a crisis, this phone gets the number to call back.");

        return back()->with('success', 'Test text sent to '.phone_format($phone).'. Type the code it shows.');
    }

    public function update(UpdateCrisisAlertsRequest $request, SaveSettings $save): RedirectResponse
    {
        $settings = ClinicSettings::current();
        $phone = $request->values()['urgent_alert_phone'];

        if ($phone !== null && $phone !== $settings->urgent_alert_phone) {
            $test = $request->session()->get(self::SESSION_KEY);
            $isProven = $test && $test['phone'] === $phone && $test['expires_at'] > now()->timestamp
                && hash_equals($test['hash'], hash_hmac('sha256', trim((string) $request->input('code')), (string) config('app.key')));
            if (! $isProven) {
                throw ValidationException::withMessages(['code' => 'Send a test text to this number and type the code it shows.']);
            }
        }

        $save->handle($settings, $request->values(), $request->input('version'));
        $request->session()->forget(self::SESSION_KEY);

        return back()->with($phone ? 'success' : 'warning', $phone ? 'Crisis alerts go to '.phone_format($phone).'.' : 'No one is texted in a crisis now. Pulse will not take live calls until someone is.');
    }
}
