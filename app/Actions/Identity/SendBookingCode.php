<?php

namespace App\Actions\Identity;

use App\Models\Organization;
use App\Models\VerificationCode;
use App\Services\SmsService;
use App\Support\BlindIndex;
use Illuminate\Support\Facades\DB;

/**
 * The online booking page texts a one-time code to the number the patient typed, before anything is
 * booked: whoever books holds that phone. It stops a page anyone can open from filling the schedule
 * with made-up requests, and lets a returning patient booking from the phone on their chart be
 * confirmed like a caller (DecideApproval). One live code per number, a few per hour; only its hash
 * is kept, and no chart is touched (there may be none yet).
 */
class SendBookingCode
{
    public function __construct(private SmsService $sms) {}

    /** @param  string  $phone  E.164 */
    public function handle(string $phone): void
    {
        $phoneHash = BlindIndex::phone($phone);
        $code = str_pad((string) random_int(0, 10 ** SendVerificationCode::DIGITS - 1), SendVerificationCode::DIGITS, '0', STR_PAD_LEFT);

        DB::transaction(function () use ($phoneHash, $code) {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ["booking-code:{$phoneHash}"]);   // two sends at once can't both pass the limit
            $sentLately = VerificationCode::where('phone_hash', $phoneHash)->where('created_at', '>=', now()->subHour())->count();
            if ($sentLately >= SendVerificationCode::MAX_PER_HOUR) {
                throw new CannotVerify('too_many_codes', 'Too many codes for this number. Try again in an hour, or call the clinic.');
            }

            VerificationCode::where('phone_hash', $phoneHash)->whereNull('verified_at')->where('expires_at', '>', now())->update(['expires_at' => now()]);   // one live code
            VerificationCode::create(['phone_hash' => $phoneHash, 'code_hash' => SendVerificationCode::hash($code), 'expires_at' => now()->addMinutes(SendVerificationCode::VALID_MINUTES)]);
        });

        $clinic = Organization::current()->name;
        $this->sms->send($phone, "{$clinic}: your code to book is {$code}. It expires in ".SendVerificationCode::VALID_MINUTES." minutes. If you didn't ask for it, ignore this text.");
    }
}
