<?php

namespace App\Actions\Portal;

use App\Mail\PortalEmail;
use App\Models\PatientAccount;
use Illuminate\Support\Facades\Mail;

/**
 * "Email me a code": a 6-digit code to sign in to the portal without the password (and the way in for
 * someone who forgot it). Only its hash is kept; it works once, for CODE_MINUTES and CheckPortalCode's
 * tries. An address with no account gets nothing, and the page says the same either way, so nobody
 * learns who has an account. At most CODES_PER_HOUR per account: each one is an email.
 */
class SendPortalCode
{
    public const CODE_MINUTES = 10;

    public const CODES_PER_HOUR = 5;

    public function handle(string $email): void
    {
        $account = PatientAccount::withEmail($email)->first();
        if ($account === null || $account->codes()->where('created_at', '>', now()->subHour())->count() >= self::CODES_PER_HOUR) {
            return;
        }

        $code = (string) random_int(100000, 999999);
        $account->codes()->create(['code_hash' => self::hash($account, $code), 'expires_at' => now()->addMinutes(self::CODE_MINUTES)]);

        Mail::to($account->email)->send(new PortalEmail(
            heading: 'Your sign-in code',
            body: 'Use this code to sign in to your client portal. It works for '.self::CODE_MINUTES.' minutes.',
            code: $code,
        ));
    }

    /** A code's hash, keyed with the app key and its account: a leaked table can't be read back into codes. */
    public static function hash(PatientAccount $account, string $code): string
    {
        return hash_hmac('sha256', "{$account->id}:{$code}", (string) config('app.key'));
    }
}
