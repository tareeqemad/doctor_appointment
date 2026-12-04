<?php

namespace App\Http\Requests\Portal;

use App\Models\PatientAccount;
use App\Support\BlindIndex;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * A client's sign-in to the portal with their password. Failed tries are counted the three ways staff
 * sign-ins are (LoginRequest): one account from one device, one device, one account; each is audited
 * (RecordSignIn), and the message never says whether the address has an account.
 */
class PortalSignInRequest extends FormRequest
{
    /** @var array<string, array{max: int, seconds: int}> */
    private const LIMITS = [
        'account-device' => ['max' => 5, 'seconds' => 60],
        'device' => ['max' => 20, 'seconds' => 600],
        'account' => ['max' => 10, 'seconds' => 900],
    ];

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:254'],
            'password' => ['required', 'string'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['email' => Str::lower(trim((string) $this->input('email')))]);
    }

    /**
     * The account the email and password belong to; fails with one message that doesn't say which was wrong.
     *
     * @throws ValidationException
     */
    public function authenticate(): PatientAccount
    {
        $this->ensureIsNotRateLimited();

        // the address is stored encrypted: the account is found by its blind index
        $credentials = ['email_hash' => BlindIndex::accountEmail($this->input('email')), 'password' => $this->input('password')];
        $guard = Auth::guard('portal');

        if (! $guard->validate($credentials)) {
            event(new Failed('portal', $guard->getLastAttempted(), ['email' => $this->input('email')]));
            foreach ($this->throttleKeys() as $limit => $key) {
                RateLimiter::hit($key, self::LIMITS[$limit]['seconds']);
            }

            throw ValidationException::withMessages(['email' => 'That email and password don’t match. Try again, or get a code by email instead.']);
        }

        RateLimiter::clear($this->throttleKeys()['account-device']);
        RateLimiter::clear($this->throttleKeys()['account']);

        /** @var PatientAccount $account */
        $account = $guard->getLastAttempted();
        $guard->getProvider()->rehashPasswordIfRequired($account, $credentials);

        return $account;
    }

    /** @throws ValidationException */
    private function ensureIsNotRateLimited(): void
    {
        foreach ($this->throttleKeys() as $limit => $key) {
            if (! RateLimiter::tooManyAttempts($key, self::LIMITS[$limit]['max'])) {
                continue;
            }
            event(new Lockout($this));
            $seconds = RateLimiter::availableIn($key);
            $wait = $seconds > 90 ? ceil($seconds / 60).' minutes' : "{$seconds} seconds";

            throw ValidationException::withMessages(['email' => "Too many tries. Try again in {$wait}, or get a code by email."]);
        }
    }

    /** @return array<string, string> limit name => rate limiter key */
    private function throttleKeys(): array
    {
        $account = BlindIndex::accountEmail((string) $this->input('email'));

        return [
            'account-device' => "portal-login:{$account}|{$this->ip()}",
            'device' => "portal-login-device:{$this->ip()}",
            'account' => "portal-login-account:{$account}",
        ];
    }
}
