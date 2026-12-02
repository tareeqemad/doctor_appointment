<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Texting\CheckTexting;
use App\Enums\Channel;
use App\Enums\Direction;
use App\Enums\MessageStatus;
use App\Enums\TextingStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ChooseTextingNumberRequest;
use App\Http\Requests\Settings\ConnectTextingRequest;
use App\Http\Requests\Settings\SendTextingTestRequest;
use App\Http\Requests\Settings\TurnOnTextingRequest;
use App\Models\ClinicMessagingAccount;
use App\Models\ClinicPhoneNumber;
use App\Models\Organization;
use App\Models\PatientMessage;
use App\Services\Sms\TwilioClient;
use App\Services\Sms\TwilioError;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Settings → Texting: the clinic's own Twilio account, which its texts go from and are billed to.
 * Set up in steps (connect, a number, a test text and the BAA, on), then watched: on, or paused
 * with why, and back on once Twilio sends again. Until it's on, messages go by email or a call.
 */
class TextingController extends Controller
{
    private const TEST_SESSION_KEY = 'settings.texting_test';

    private const TEST_VALID_MINUTES = 10;

    private const TESTS_PER_HOUR = 5;

    public function show(Request $request): Response
    {
        $account = ClinicMessagingAccount::with('phoneNumber', 'baaConfirmedBy:id,name')->first();
        $step = match (true) {
            $account === null => 'connect',
            $account->status === TextingStatus::Off && ($account->phone_number_id === null || $request->query('change') === 'number') => 'number',
            $account->status === TextingStatus::Off => 'turn_on',
            $request->query('change') === 'number' => 'number',
            default => 'on',
        };

        return Inertia::render('settings/Texting', [
            'step' => $step,
            'account' => $account ? [
                'sid' => $account->maskedSid(),
                'name' => $account->account_name,
                'status' => badge($account->status),
                'paused_reason' => $account->paused_reason,
                'balance_cents' => $account->balance_cents,
                'currency' => $account->balance_currency,
                'checked' => $account->checked_at?->diffForHumans(),
                'number' => $account->phoneNumber ? phone_format($account->phoneNumber->number) : null,
                'registration' => $account->phoneNumber?->registration ? badge($account->phoneNumber->registration) : null,
                'registration_advice' => $account->phoneNumber?->registration?->advice(),
                'low_balance_cents' => (int) config('services.sms.low_balance_cents'),
                'baa' => $account->baa_confirmed_at ? "{$account->baaConfirmedBy?->name}, {$account->baa_confirmed_at->setTimezone(Organization::current()->timezone)->format('M j, Y')}" : null,
            ] : null,
            'numbers' => $step === 'number' ? $this->numbers($account) : null,
            'month' => $account?->status === TextingStatus::Off ? null : $this->thisMonth(),
            'testSentTo' => ($test = $request->session()->get(self::TEST_SESSION_KEY)) && $test['expires_at'] > now()->timestamp ? phone_format($test['phone']) : null,
        ]);
    }

    /** Checks the SID and token with Twilio before keeping them. A new account starts over; a new token for the same one keeps its number. */
    public function connect(ConnectTextingRequest $request, CheckTexting $check): RedirectResponse
    {
        try {
            $twilio = (new TwilioClient($request->input('account_sid'), $request->input('auth_token')))->account();
        } catch (TwilioError $error) {
            throw ValidationException::withMessages(['auth_token' => $error->httpStatus === 401 ? "Twilio didn't accept these. Check both in Twilio Console → Account info." : $error->getMessage()]);
        }

        $account = ClinicMessagingAccount::firstOrNew();
        if ($account->exists && $account->account_sid !== $request->input('account_sid')) {
            $account->fill(['phone_number_id' => null, 'status' => TextingStatus::Off, 'paused_reason' => null, 'baa_confirmed_at' => null, 'baa_confirmed_by_user_id' => null]);
        }
        $account->fill([...$request->only('account_sid', 'auth_token'), 'account_name' => $twilio['name']])->save();
        $check->handle($account);   // a paused account whose token was the trouble comes back on

        return to_route('settings.texting')->with('success', "Connected to {$twilio['name']}.");
    }

    /** The number texts go from: its incoming texts now come to Vistora. */
    public function number(ChooseTextingNumberRequest $request): RedirectResponse
    {
        $account = ClinicMessagingAccount::firstOrFail();
        $chosen = collect($this->numbers($account)['numbers'])->firstWhere('sid', $request->input('number_sid'));
        if ($chosen === null || ! $chosen['sms']) {
            throw ValidationException::withMessages(['number_sid' => "That number isn't in this Twilio account, or can't text."]);
        }
        $owner = DB::selectOne('SELECT organization_id FROM tenant_for_inbound_number(?)', [$chosen['number']])?->organization_id;
        if ($owner !== null && $owner !== tenant_id()) {
            throw ValidationException::withMessages(['number_sid' => 'Another clinic on Vistora uses this number.']);
        }

        try {
            TwilioClient::for($account)->pointTextsHere($chosen['sid']);
        } catch (TwilioError $error) {
            throw ValidationException::withMessages(['number_sid' => $error->getMessage()]);
        }
        $number = ClinicPhoneNumber::updateOrCreate(['number' => $chosen['number']], ['provider_sid' => $chosen['sid'], 'can_receive_sms' => true, 'is_active' => true]);
        $account->update(['phone_number_id' => $number->id]);

        return to_route('settings.texting')->with('success', 'Texts go from '.phone_format($chosen['number']).'. Replies come to your inbox.');
    }

    /** A code to a staff mobile, from the chosen number: texting goes on only once it arrived. */
    public function test(SendTextingTestRequest $request): RedirectResponse
    {
        $account = ClinicMessagingAccount::with('phoneNumber')->firstOrFail();
        abort_if($account->phoneNumber === null, 409, 'Choose a number first.');
        if (RateLimiter::tooManyAttempts($limit = 'texting-test:'.tenant_id(), self::TESTS_PER_HOUR)) {
            throw ValidationException::withMessages(['phone' => 'Too many test texts. Try again in an hour.']);
        }
        RateLimiter::hit($limit, 3600);

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        try {
            TwilioClient::for($account)->send($account->phoneNumber->number, $request->input('phone'), Organization::current()->name.": your Vistora texting test code is {$code}.");
        } catch (TwilioError $error) {
            throw ValidationException::withMessages(['phone' => "The test didn't go: {$error->getMessage()}"]);
        }
        $request->session()->put(self::TEST_SESSION_KEY, ['phone' => $request->input('phone'), 'hash' => hash_hmac('sha256', $code, (string) config('app.key')), 'expires_at' => now()->addMinutes(self::TEST_VALID_MINUTES)->timestamp]);

        return back()->with('success', 'Test text sent to '.phone_format($request->input('phone')).'. Type the code it shows.');
    }

    public function turnOn(TurnOnTextingRequest $request): RedirectResponse
    {
        $test = $request->session()->get(self::TEST_SESSION_KEY);
        if (! $test || $test['expires_at'] < now()->timestamp || ! hash_equals($test['hash'], hash_hmac('sha256', $request->input('code'), (string) config('app.key')))) {
            throw ValidationException::withMessages(['code' => "That isn't the code from the test text (or it's over 10 minutes old)."]);
        }

        $account = ClinicMessagingAccount::firstOrFail();
        abort_if($account->phone_number_id === null, 409, 'Choose a number first.');
        $account->update(['status' => TextingStatus::On, 'paused_reason' => null, 'baa_confirmed_at' => now(), 'baa_confirmed_by_user_id' => $request->user()->id]);
        $request->session()->forget(self::TEST_SESSION_KEY);

        return to_route('settings.texting')->with('success', 'Texting is on: messages go by text from now on.');
    }

    /** Twilio's word now: balance, and on again once it sends. */
    public function check(CheckTexting $check): RedirectResponse
    {
        $why = $check->handle(ClinicMessagingAccount::firstOrFail());

        return back()->with($why ? 'warning' : 'success', $why ?? 'Twilio sends: all good.');
    }

    /** Forgets the account and its token: messages go by email or a call. Nothing changes in Twilio. */
    public function destroy(): RedirectResponse
    {
        ClinicMessagingAccount::firstOrFail()->delete();

        return to_route('settings.texting')->with('success', 'Twilio disconnected: messages go by email or a call until texting is on again.');
    }

    /** @return array{numbers: list<array{sid: string, number: string, label: string, sms: bool}>, error: ?string} */
    private function numbers(ClinicMessagingAccount $account): array
    {
        try {
            return ['numbers' => collect(TwilioClient::for($account)->numbers())->map(fn (array $number) => [...$number, 'label' => phone_format($number['number'])])->all(), 'error' => null];
        } catch (TwilioError $error) {
            return ['numbers' => [], 'error' => $error->getMessage()];
        }
    }

    /** @return array{sent: int, delivered: int, failed: int} this month's texts from the clinic */
    private function thisMonth(): array
    {
        $counts = PatientMessage::query()->where('channel', Channel::Sms)->where('direction', Direction::Outbound)->where('created_at', '>=', now()->startOfMonth())
            ->toBase()->selectRaw('status, count(*) AS n')->groupBy('status')->pluck('n', 'status');

        return [
            'sent' => (int) $counts->sum(),
            'delivered' => (int) ($counts[MessageStatus::Delivered->value] ?? 0),
            'failed' => (int) ($counts[MessageStatus::Failed->value] ?? 0),
        ];
    }
}
