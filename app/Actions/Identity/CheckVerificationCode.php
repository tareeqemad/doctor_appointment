<?php

namespace App\Actions\Identity;

use App\Enums\VerificationMethod;
use App\Models\AgentConversation;
use App\Models\IdentityVerification;
use App\Models\Task;
use App\Models\VerificationCode;
use Illuminate\Support\Facades\DB;

/** The caller reads back the code: right, and they hold the chart's phone (recorded as a passed check). A code has a few tries. */
class CheckVerificationCode
{
    public const MAX_TRIES = 3;

    public function handle(AgentConversation|Task $for, string $code): bool
    {
        $column = $for instanceof Task ? 'task_id' : 'agent_conversation_id';

        return DB::transaction(function () use ($for, $column, $code) {
            $live = VerificationCode::where($column, $for->id)->whereNull('verified_at')->where('expires_at', '>', now())->latest('id')->lockForUpdate()->first()
                ?? throw new CannotVerify('no_code', 'There is no code waiting: send one first (it lasts '.SendVerificationCode::VALID_MINUTES.' minutes).');
            if ($live->attempts >= self::MAX_TRIES) {
                throw new CannotVerify('code_locked', 'Too many wrong codes. Offer a callback instead.');
            }

            $isRight = hash_equals($live->code_hash, SendVerificationCode::hash(trim($code)));
            $live->update(['attempts' => $live->attempts + 1, 'verified_at' => $isRight ? now() : null]);

            IdentityVerification::create([
                'patient_id' => $live->patient_id,
                $column => $for->id,
                'method' => VerificationMethod::SmsCode,
                'is_successful' => $isRight,
            ]);

            return $isRight;
        });
    }
}
