<?php

namespace App\Actions\Access;

use App\Actions\Audit\RecordAuditEvent;
use App\Enums\AuditAction;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\Role;
use App\Models\User;
use App\Notifications\StaffInvitation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Someone joins the current clinic's team with a role. A person is one account everywhere (users are
 * not a clinic's): someone new gets an account with no usable password and an invitation to choose
 * one; someone who works at another clinic is added and told to sign in. A former member is taken
 * back. Who invited whom is in the audit trail.
 */
class InviteStaff
{
    public function __construct(private RecordAuditEvent $audit) {}

    public function handle(string $name, string $email, Role $role, User $invitedBy): OrganizationUser
    {
        $membership = DB::transaction(function () use ($name, $email, $role) {
            $user = User::whereRaw('lower(email) = ?', [Str::lower($email)])->first()
                ?? User::create(['name' => $name, 'email' => Str::lower($email), 'password' => Str::random(64)]);   // nobody knows it: the invitation sets theirs

            $membership = OrganizationUser::firstWhere('user_id', $user->id);
            if ($membership?->is_active) {
                throw ValidationException::withMessages(['email' => "{$user->name} is already on the team."]);
            }
            $membership ??= new OrganizationUser(['user_id' => $user->id]);
            $membership->fill(['is_active' => true, 'invited_at' => now(), 'joined_at' => null])->save();
            $membership->roles()->sync([$role->id => ['organization_id' => $membership->organization_id]]);

            return $membership;
        });

        $this->audit->handle(AuditAction::Create, $membership, changes: ['role' => $role->slug]);
        $this->send($membership, $invitedBy);

        return $membership;
    }

    /** The invitation email (again, for one that wasn't opened): a password link only for someone who never set one. */
    public function send(OrganizationUser $membership, User $invitedBy): void
    {
        $user = $membership->user;
        $link = null;
        if ($user->last_login_at === null) {
            $token = Password::broker('invites')->createToken($user);
            $link = route('password.reset', ['token' => $token, 'email' => $user->email, 'invited' => 1]);
        }

        $user->notify(new StaffInvitation(Organization::current()->name, $invitedBy->name, $link));
        $membership->update(['invited_at' => now()]);
    }
}
