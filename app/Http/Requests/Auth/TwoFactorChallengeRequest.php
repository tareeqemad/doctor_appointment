<?php

namespace App\Http\Requests\Auth;

use App\Actions\Audit\RecordAuditEvent;
use App\Enums\AuditAction;
use App\Models\User;
use App\Services\TwoFactorService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/** The second step of signing in: a code from the authenticator app, or one recovery code. */
class TwoFactorChallengeRequest extends FormRequest
{
    /** Wrong codes allowed per account before a pause (a 6-digit code must not be guessable). */
    private const MAX_ATTEMPTS = 5;

    private const DECAY_SECONDS = 300;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'code' => ['nullable', 'required_without:recovery_code', 'digits:6'],
            'recovery_code' => ['nullable', 'string', 'max:20'],
            'trust' => ['boolean'],
        ];
    }

    /** Clearer than the default "required without" wording. */
    public function messages(): array
    {
        return [
            'code.required_without' => 'Enter the 6-digit code from your authenticator app.',
            'code.digits' => 'The code has 6 digits.',
        ];
    }

    /**
     * The user whose code (or recovery code) is right; fails with one message otherwise.
     *
     * @throws ValidationException
     */
    public function verifiedUser(User $user, TwoFactorService $twoFactor, RecordAuditEvent $recordAuditEvent): User
    {
        $key = "two-factor:{$user->id}";
        $field = $this->filled('recovery_code') ? 'recovery_code' : 'code';

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            $minutes = (int) ceil(RateLimiter::availableIn($key) / 60);

            throw ValidationException::withMessages([$field => "Too many wrong codes. Try again in {$minutes} minutes."]);
        }

        $passed = $field === 'recovery_code'
            ? $twoFactor->useRecoveryCode($user, $this->input('recovery_code'))
            : $twoFactor->verify($user, $this->input('code'));

        if (! $passed) {
            RateLimiter::hit($key, self::DECAY_SECONDS);
            $recordAuditEvent->handle(AuditAction::MfaFailed, $user);

            throw ValidationException::withMessages([
                $field => $field === 'recovery_code' ? 'That recovery code is not valid.' : 'That code is not right. Codes change every 30 seconds.',
            ]);
        }

        RateLimiter::clear($key);

        if ($field === 'recovery_code') {
            $recordAuditEvent->handle(AuditAction::RecoveryCodeUsed, $user);
        }

        return $user;
    }
}
