<?php

namespace App\Actions\Identity;

use App\Models\VerificationCode;
use App\Support\BlindIndex;
use Illuminate\Support\Facades\DB;

/** The patient types the code from the booking page's text: right, and they hold that number. A code has a few tries. */
class CheckBookingCode
{
    /** @param  string  $phone  E.164 */
    public function handle(string $phone, string $code): bool
    {
        $phoneHash = BlindIndex::phone($phone);

        return DB::transaction(function () use ($phoneHash, $code) {
            $live = VerificationCode::where('phone_hash', $phoneHash)->whereNull('verified_at')->where('expires_at', '>', now())->latest('id')->lockForUpdate()->first()
                ?? throw new CannotVerify('no_code', 'That code has expired. Send a new one.');
            if ($live->attempts >= CheckVerificationCode::MAX_TRIES) {
                throw new CannotVerify('code_locked', 'Too many wrong codes. Send a new one.');
            }

            $isRight = hash_equals($live->code_hash, SendVerificationCode::hash(trim($code)));
            $live->update(['attempts' => $live->attempts + 1, 'verified_at' => $isRight ? now() : null]);

            return $isRight;
        });
    }
}
