<?php

namespace App\Http\Requests\Auth;

use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    /**
     * Failed sign-ins allowed before a pause, counted three ways: one account from one device
     * (someone guessing), one device across accounts (one password tried on many emails), and one
     * account across devices (a spread-out attack on one person).
     *
     * @var array<string, array{max: int, seconds: int}>
     */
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
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string'],
            'remember' => ['boolean'],
        ];
    }

    /** Emails are stored lower-case (unique index on lower(email)). */
    protected function prepareForValidation(): void
    {
        $this->merge(['email' => Str::lower(trim((string) $this->input('email')))]);
    }

    /**
     * Sign the user in, or fail with one message that doesn't reveal whether the email exists.
     *
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        if (! Auth::attempt($this->only('email', 'password'), $this->boolean('remember'))) {
            foreach ($this->throttleKeys() as $limit => $key) {
                RateLimiter::hit($key, self::LIMITS[$limit]['seconds']);
            }

            throw ValidationException::withMessages(['email' => 'These credentials do not match our records.']);
        }

        // A device keeps its count: signing in to one's own account must not reset an attack on others.
        RateLimiter::clear($this->throttleKeys()['account-device']);
        RateLimiter::clear($this->throttleKeys()['account']);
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

            throw ValidationException::withMessages([
                'email' => "Too many sign-in attempts. Try again in {$wait}.",
            ]);
        }
    }

    /** @return array<string, string> limit name => rate limiter key */
    private function throttleKeys(): array
    {
        $email = Str::transliterate((string) $this->input('email'));

        return [
            'account-device' => "login:{$email}|{$this->ip()}",
            'device' => "login-device:{$this->ip()}",
            'account' => "login-account:{$email}",
        ];
    }
}
