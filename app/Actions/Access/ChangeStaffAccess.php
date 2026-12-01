<?php

namespace App\Actions\Access;

use App\Actions\Audit\RecordAuditEvent;
use App\Enums\AuditAction;
use App\Enums\Permission;
use App\Models\OrganizationUser;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A member's role, or whether they can still sign in to this clinic (their account and history stay:
 * a member is turned off, never deleted). Nobody turns off or demotes themselves, and the clinic is
 * never left without someone who can manage its team.
 */
class ChangeStaffAccess
{
    public function __construct(private RecordAuditEvent $audit) {}

    public function handle(OrganizationUser $membership, Role $role, bool $isActive, User $by): void
    {
        DB::transaction(function () use ($membership, $role, $isActive, $by) {
            // one change at a time per clinic: two admins can't each remove the other
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['team:'.$membership->organization_id]);

            $staysManager = $isActive && in_array(Permission::StaffManage->value, $role->permissions, true);
            if ($membership->user_id === $by->id && ! $staysManager) {
                throw ValidationException::withMessages(['role' => "You can't remove your own access to the team. Ask another admin."]);
            }
            if (! $staysManager && ! $this->anotherManager($membership)) {
                throw ValidationException::withMessages(['role' => 'Someone must still be able to manage the team: give this role to another member first.']);
            }

            $membership->update(['is_active' => $isActive]);
            $membership->roles()->sync([$role->id => ['organization_id' => $membership->organization_id]]);
        });

        $this->audit->handle(AuditAction::Update, $membership, changes: ['role' => $role->slug, 'is_active' => $isActive]);
    }

    /** Another active member who can manage the team. */
    private function anotherManager(OrganizationUser $membership): bool
    {
        return OrganizationUser::query()
            ->whereKeyNot($membership->id)
            ->where('is_active', true)
            ->whereHas('roles', fn ($roles) => $roles->whereJsonContains('permissions', Permission::StaffManage->value))
            ->exists();
    }
}
