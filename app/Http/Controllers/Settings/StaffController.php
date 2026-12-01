<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Access\ChangeStaffAccess;
use App\Actions\Access\InviteStaff;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\InviteStaffRequest;
use App\Http\Requests\Settings\UpdateStaffRequest;
use App\Models\OrganizationUser;
use App\Models\Role;
use Carbon\CarbonInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Settings → Staff & roles: who can sign in to the clinic and with which role. Members are invited by
 * email, given a role, and turned off when they leave (never deleted: their name stays on what they
 * did). Members are addressed by their membership's id, never their account's.
 */
class StaffController extends Controller
{
    private const PER_PAGE = 50;

    public function index(Request $request): Response
    {
        $query = OrganizationUser::query()
            ->with('user', 'roles')
            ->join('users', 'users.id', '=', 'organization_user.user_id')
            ->select('organization_user.*')
            ->orderByDesc('organization_user.is_active')
            ->orderBy('users.name')
            ->orderBy('organization_user.id');

        return Inertia::render('settings/Staff', [
            'members' => Inertia::scroll(fn () => (clone $query)->simplePaginate(self::PER_PAGE)->through(fn (OrganizationUser $member) => [
                'id' => $member->id,
                'name' => $member->user->name,
                'email' => $member->user->email,
                'role' => $member->roles->first()?->slug,
                'role_label' => $member->roles->first()?->name ?? 'No role',
                'is_active' => $member->is_active,
                'is_you' => $member->user_id === $request->user()->id,
                'status' => match (true) {
                    ! $member->is_active => ['label' => 'Turned off', 'tone' => 'secondary'],
                    $member->user->last_login_at === null || $member->user->last_login_at->lt($member->invited_at ?? $member->created_at) => ['label' => 'Invited '.self::ago($member->invited_at ?? $member->created_at), 'tone' => 'warning'],
                    default => ['label' => 'Active', 'tone' => 'success'],
                },
                'is_pending' => $member->is_active && ($member->user->last_login_at === null || $member->user->last_login_at->lt($member->invited_at ?? $member->created_at)),
                'last_sign_in' => $member->user->last_login_at ? self::ago($member->user->last_login_at) : 'Never',
            ])),
            'total' => fn () => $query->count(),
            'roles' => Role::query()->whereNull('organization_id')->orWhere('organization_id', tenant_id())->orderByDesc('is_system')->orderBy('id')->get()
                ->map(fn (Role $role) => ['value' => $role->slug, 'label' => $role->name, 'permissions' => count($role->permissions)]),
        ]);
    }

    public function store(InviteStaffRequest $request, InviteStaff $invite): RedirectResponse
    {
        $member = $invite->handle($request->input('name'), $request->input('email'), $this->role($request->input('role')), $request->user());

        return back()->with('success', "Invited {$member->user->name}. They'll get an email to join.");
    }

    public function update(UpdateStaffRequest $request, OrganizationUser $member, ChangeStaffAccess $change): RedirectResponse
    {
        $change->handle($member, $this->role($request->input('role')), $request->boolean('is_active'), $request->user());

        return back()->with('success', "Saved {$member->user->name}'s access.");
    }

    public function resend(Request $request, OrganizationUser $member, InviteStaff $invite): RedirectResponse
    {
        $invite->send($member, $request->user());

        return back()->with('success', "Sent {$member->user->name} a new invitation.");
    }

    /** The clinic's own role with that slug, else the built-in one. */
    private function role(string $slug): Role
    {
        return Role::query()->where('slug', $slug)->where(fn ($q) => $q->where('organization_id', tenant_id())->orWhereNull('organization_id'))
            ->orderByRaw('organization_id IS NULL')->firstOrFail();
    }

    /** "just now" under a minute, else "3 days ago". */
    private static function ago(CarbonInterface $at): string
    {
        return $at->gt(now()->subMinute()) ? 'just now' : $at->diffForHumans();
    }
}
