<?php

namespace App\Actions\Portal;

use App\Models\PatientAccount;
use App\Models\PatientAccountCode;
use Illuminate\Support\Facades\DB;

/**
 * The code someone typed: right for the account's latest unused code, in time, and within MOST_TRIES.
 * A right code is used up and proves the address is theirs; a wrong one counts against it.
 */
class CheckPortalCode
{
    public const MOST_TRIES = 5;

    /** @return PatientAccount|null the account it signs in to, or null when it doesn't */
    public function handle(string $email, string $code): ?PatientAccount
    {
        $account = PatientAccount::withEmail($email)->first();
        if ($account === null) {
            return null;
        }

        return DB::transaction(function () use ($account, $code) {
            $latest = PatientAccountCode::where('patient_account_id', $account->id)
                ->whereNull('used_at')->where('expires_at', '>', now())->where('attempts', '<', self::MOST_TRIES)
                ->latest('id')->lockForUpdate()->first();
            if ($latest === null) {
                return null;
            }
            if (! hash_equals($latest->code_hash, SendPortalCode::hash($account, $code))) {
                $latest->increment('attempts');

                return null;
            }

            $latest->update(['used_at' => now()]);
            $account->email_verified_at ??= now();
            $account->save();

            return $account;
        });
    }
}
