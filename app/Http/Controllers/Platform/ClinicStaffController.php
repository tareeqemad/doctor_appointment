<?php

namespace App\Http\Controllers\Platform;

use App\Actions\Access\ChangeStaffAccess;
use App\Actions\Access\InviteStaff;
use App\Actions\Access\IssueTemporaryPassword;
use App\Http\Controllers\Controller;
use App\Http\Requests\Platform\UpdateStaffAccessRequest;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Platform support for a clinic's staff: send an invitation again, hand someone locked out a password
 * for one sign-in, turn a member's access off or back on. Each runs as the clinic (its rules, its audit
 * trail): the same actions its own admins use, so the clinic is never left without one.
 */
class ClinicStaffController extends Controller
{
    public function __construct(private TenantContext $tenant) {}

    public function resend(Request $request, Organization $organization, int $member, InviteStaff $invite): RedirectResponse
    {
        $this->tenant->within($organization->id, fn () => $invite->send($this->member($organization, $member), $request->user()));

        return back()->with('success', 'Invitation sent again.');
    }

    public function temporaryPassword(Organization $organization, int $member, IssueTemporaryPassword $issue): RedirectResponse
    {
        $membership = $this->member($organization, $member);
        abort_if($membership->user->isPlatformStaff(), 403, 'Platform staff reset their own password.');
        $password = $this->tenant->within($organization->id, fn () => $issue->handle($membership));

        // shown once, on the next page only: hand it over by phone, never by email
        return back()->with('temporary_password', ['name' => $membership->user->name, 'password' => $password]);
    }

    public function access(UpdateStaffAccessRequest $request, Organization $organization, int $member, ChangeStaffAccess $change): RedirectResponse
    {
        $membership = $this->member($organization, $member);
        $this->tenant->within($organization->id, fn () => $change->handle($membership, $membership->roles()->firstOrFail(), $request->boolean('is_active'), $request->user()));

        return back()->with('success', $request->boolean('is_active') ? 'Access is back on.' : 'Access is off: they can no longer sign in to this clinic.');
    }

    private function member(Organization $organization, int $member): OrganizationUser
    {
        return OrganizationUser::where('organization_id', $organization->id)->with('user')->findOrFail($member);
    }
}
