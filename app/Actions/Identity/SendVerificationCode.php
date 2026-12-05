<?php

namespace App\Actions\Identity;

use App\Actions\Messages\TextPatient;
use App\Models\AgentConversation;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientContact;
use App\Models\Task;
use App\Models\VerificationCode;
use App\Services\SmsService;
use Illuminate\Support\Facades\DB;

/**
 * Texts a one-time code to the phone on the patient's chart (never to a number the caller gives:
 * the point is to prove they hold the chart's phone). For a client under 18 that may be a guardian's
 * phone on file: the one calling, when it takes texts, else the client's own, else another guardian's. One code is live at a time per call or
 * callback; a few per hour at most. Only its hash is kept, and the patient's file keeps the text
 * without the code.
 */
class SendVerificationCode
{
    public const DIGITS = 6;

    public const VALID_MINUTES = 10;

    /** Codes per call (or callback) per hour: enough for a typo in the number, not for guessing. */
    public const MAX_PER_HOUR = 3;

    public function __construct(private TextPatient $textPatient) {}

    /** @return string the phone it went to, as "ending in 0142" */
    public function handle(Patient $patient, AgentConversation|Task $for): string
    {
        [$number, $guardian] = $this->sendTo($patient, $for);
        $column = $for instanceof Task ? 'task_id' : 'agent_conversation_id';

        $code = str_pad((string) random_int(0, 10 ** self::DIGITS - 1), self::DIGITS, '0', STR_PAD_LEFT);

        DB::transaction(function () use ($patient, $for, $column, $code) {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ["verification-code:{$column}:{$for->id}"]);   // two sends at once can't both pass the limit
            $sentLately = VerificationCode::where($column, $for->id)->where('created_at', '>=', now()->subHour())->count();
            if ($sentLately >= self::MAX_PER_HOUR) {
                throw new CannotVerify('too_many_codes', 'Too many codes for this call. Offer a callback instead.');
            }

            VerificationCode::where($column, $for->id)->whereNull('verified_at')->where('expires_at', '>', now())->update(['expires_at' => now()]);   // one live code
            VerificationCode::create([
                'patient_id' => $patient->id,
                $column => $for->id,
                'code_hash' => self::hash($code),
                'expires_at' => now()->addMinutes(self::VALID_MINUTES),
            ]);
        });

        $clinic = Organization::current()->name;
        $this->textPatient->handle(
            $patient,
            "{$clinic}: your code is {$code}. Give it only to {$clinic} on the call you're on now. It expires in ".self::VALID_MINUTES.' minutes.',
            keptAs: "{$clinic}: a one-time code was texted to confirm a call (the code is not kept).",
            to: $guardian,
        );

        return phone_hint($number);
    }

    /** Whether a code can be texted for this caller (to the chart's phone, or a guardian's). */
    public function canSend(Patient $patient, AgentConversation|Task $for): bool
    {
        try {
            return (bool) $this->sendTo($patient, $for);
        } catch (CannotVerify) {
            return false;
        }
    }

    /** @return array{0: string, 1: ?PatientContact} the number the code goes to, and the guardian it is, if it's one's */
    private function sendTo(Patient $patient, AgentConversation|Task $for): array
    {
        $calling = $for instanceof Task ? $for->callback_phone_hash : $for->caller_phone_hash;
        $guardians = $patient->isMinor() && SmsService::canText($patient->organization_id) ? $patient->guardians()->get()->filter->takesTexts() : collect();
        $guardian = $guardians->firstWhere('phone_hash', $calling) ?? ($patient->reachablePhone() === null ? $guardians->first() : null);

        if ($guardian !== null) {
            return [$guardian->phone, $guardian];
        }
        $phone = $patient->reachablePhone() ?? throw new CannotVerify('no_phone', 'No phone on the chart takes texts. Offer a callback instead.');

        return [$phone->number, null];
    }

    public static function hash(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }
}
