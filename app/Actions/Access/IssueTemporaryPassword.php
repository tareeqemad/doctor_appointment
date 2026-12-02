<?php

namespace App\Actions\Access;

use App\Actions\Audit\RecordAuditEvent;
use App\Enums\AuditAction;
use App\Models\OrganizationUser;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Support for someone locked out of a clinic: a new password the platform hands them, good for one
 * sign-in (they choose their own at once, RequireOwnPassword). Signed out everywhere first; two-step
 * verification stays on, so the password alone opens nothing that it didn't before. Audited.
 */
class IssueTemporaryPassword
{
    /** Easy to read out: no 0/O or 1/l/I. */
    private const LETTERS = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    private const LENGTH = 16;

    public function __construct(private RecordAuditEvent $audit) {}

    /** @return string the password, shown once to whoever hands it over */
    public function handle(OrganizationUser $membership): string
    {
        $password = collect(range(1, self::LENGTH))->map(fn () => self::LETTERS[random_int(0, strlen(self::LETTERS) - 1)])->implode('');
        $user = $membership->user;

        DB::transaction(function () use ($user, $password) {
            $user->forceFill(['password' => $password, 'is_password_temporary' => true, 'remember_token' => Str::random(60)])->save();
            if (config('session.driver') === 'database') {
                DB::table('sessions')->where('user_id', $user->id)->delete();   // whoever was signed in as them, isn't
            }
        });
        $this->audit->handle(AuditAction::Update, $membership, changes: ['password' => 'temporary, issued by platform support']);

        return $password;
    }
}
