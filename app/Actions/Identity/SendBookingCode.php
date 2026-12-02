<?php

namespace App\Actions\Identity;

use App\Models\ClinicMessagingAccount;
use App\Models\Organization;
use App\Models\VerificationCode;
use App\Services\SmsService;
use App\Support\BlindIndex;
use App\Support\UsPhone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The online booking page texts a one-time code to the number the patient typed, before anything is
 * booked: whoever books holds that phone. It stops a page anyone can open from filling the schedule
 * with made-up requests, and lets a returning patient booking from the phone on their chart be
 * confirmed like a caller (DecideApproval). One live code per number, a few per hour; only its hash
 * is kept, and no chart is touched (there may be none yet).
 */
class SendBookingCode
{
    /**
     * A clinic's booking page sends at most this many codes, whoever asks: a real clinic's patients
     * stay far below it, and a script cycling numbers and addresses (SMS pumping) can't run up the
     * clinic's texting bill. Past it, the page asks patients to call.
     */
    public const CLINIC_CODES_PER_HOUR = 30;

    public const CLINIC_CODES_PER_DAY = 150;

    public function __construct(private SmsService $sms) {}

    /** @param  string  $phone  E.164 */
    public function handle(string $phone): void
    {
        if (! ClinicMessagingAccount::canText(tenant_id())) {
            throw new CannotVerify('no_texting', "We can't text a code right now. Please call ".Organization::current()->name.' to book.');
        }
        if (! UsPhone::canBePersonal($phone)) {
            throw new CannotVerify('not_a_mobile', "That number can't get texts. Enter a US mobile number.");
        }

        $phoneHash = BlindIndex::phone($phone);
        $code = str_pad((string) random_int(0, 10 ** SendVerificationCode::DIGITS - 1), SendVerificationCode::DIGITS, '0', STR_PAD_LEFT);

        DB::transaction(function () use ($phoneHash, $code) {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['booking-codes:'.tenant_id()]);   // two sends at once can't both pass the limits
            $this->ensureClinicUnderLimits();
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

    /** @throws CannotVerify when the clinic's page has sent its share of codes for now */
    private function ensureClinicUnderLimits(): void
    {
        $sent = fn ($since) => VerificationCode::whereNotNull('phone_hash')->where('created_at', '>=', $since)->count();   // verification_codes_online_by_time

        if ($sent(now()->subHour()) >= self::CLINIC_CODES_PER_HOUR || $sent(now()->subDay()) >= self::CLINIC_CODES_PER_DAY) {
            Log::warning('Booking page code limit reached', ['organization_id' => tenant_id()]);   // for the platform: someone may be abusing it

            throw new CannotVerify('clinic_busy', 'We can\'t text a code right now. Please call '.Organization::current()->name.' to book.');
        }
    }
}
