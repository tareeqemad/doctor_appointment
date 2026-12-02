<?php

namespace App\Models;

use App\Enums\Permission;
use App\Enums\PlatformRole;
use App\Models\Concerns\RecordsAuthors;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

#[Fillable(['name', 'email', 'password', 'is_password_temporary'])]
#[Hidden(['password', 'remember_token', 'mfa_secret', 'mfa_recovery_codes'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, RecordsAuthors;

    /** A new account's password is its own unless it was handed over (TrialServerSeeder, WiseMindClinicSeeder). */
    protected $attributes = ['is_password_temporary' => false];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'mfa_enabled_at' => 'datetime',
            'mfa_secret' => 'encrypted',
            'mfa_recovery_codes' => 'array',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'is_password_temporary' => 'boolean',
        ];
    }

    /**
     * Organizations this user works for (pivot: OrganizationUser, with its roles).
     *
     * @return BelongsToMany<Organization, $this>
     */
    public function organizations(): BelongsToMany
    {
        return $this->belongsToMany(Organization::class)
            ->using(OrganizationUser::class)
            ->withPivot('id', 'is_active', 'invited_at', 'joined_at')
            ->withTimestamps();
    }

    /** @return HasOne<Provider, $this> */
    public function provider(): HasOne
    {
        return $this->hasOne(Provider::class);
    }

    /** @return HasOne<PlatformStaff, $this> */
    public function platformStaff(): HasOne
    {
        return $this->hasOne(PlatformStaff::class);
    }

    /** @var array<int, list<string>> permission values per organization, for this request */
    private array $permissionsByOrganization = [];

    /** @var Collection<int, object>|null */
    private ?Collection $clinicList = null;

    private ?bool $isPlatformStaff = null;

    /**
     * Clinics this user may enter (active membership in an active clinic). Read through the
     * organizations_for_user() database function because no clinic is chosen yet, so RLS hides the rows.
     *
     * @return Collection<int, object{organization_id: int, ulid: string, name: string}>
     */
    public function clinics(): Collection
    {
        return $this->clinicList ??= collect(DB::select('SELECT * FROM organizations_for_user(?)', [$this->id]));
    }

    /** @return list<string> permission values from every role this user holds in the organization */
    public function permissionsIn(int $organizationId): array
    {
        return $this->permissionsByOrganization[$organizationId] ??= Role::query()
            ->join('organization_user_role', 'organization_user_role.role_id', '=', 'roles.id')
            ->join('organization_user', 'organization_user.id', '=', 'organization_user_role.organization_user_id')
            ->where('organization_user.organization_id', $organizationId)
            ->where('organization_user.user_id', $this->id)
            ->where('organization_user.is_active', true)
            ->pluck('roles.permissions')
            ->flatten()
            ->unique()
            ->values()
            ->all();
    }

    /** @return list<string> names of the roles this user holds in the organization ("Front desk", …) */
    public function roleNamesIn(int $organizationId): array
    {
        return Role::query()
            ->join('organization_user_role', 'organization_user_role.role_id', '=', 'roles.id')
            ->join('organization_user', 'organization_user.id', '=', 'organization_user_role.organization_user_id')
            ->where('organization_user.organization_id', $organizationId)
            ->where('organization_user.user_id', $this->id)
            ->orderBy('roles.name')
            ->distinct()
            ->pluck('roles.name')
            ->all();
    }

    /** Active members of the clinic who hold the permission through one of their roles (e.g. its admins: settings.manage). */
    public function scopeWithPermissionIn(Builder $query, Permission $permission, int $organizationId): Builder
    {
        return $query->whereIn('users.id', fn ($members) => $members->select('organization_user.user_id')->from('organization_user')
            ->join('organization_user_role', 'organization_user_role.organization_user_id', '=', 'organization_user.id')
            ->join('roles', 'roles.id', '=', 'organization_user_role.role_id')
            ->where('organization_user.organization_id', $organizationId)
            ->where('organization_user.is_active', true)
            ->whereJsonContains('roles.permissions', $permission->value));
    }

    /** In the current clinic. Use ->can('patients.view') in code; this is what the Gate calls. */
    public function hasPermission(Permission $permission): bool
    {
        return tenant_id() !== null && in_array($permission->value, $this->permissionsIn(tenant_id()), true);
    }

    /** Two-step verification is on: signing in also needs a code from an authenticator app. */
    public function hasTwoFactor(): bool
    {
        return $this->mfa_enabled_at !== null && $this->mfa_secret !== null;
    }

    /** Their role on the platform's staff, or null for someone who isn't (or no longer is). */
    public function platformRole(): ?PlatformRole
    {
        return $this->platformStaff()->where('is_active', true)->first()?->role;
    }

    public function isPlatformStaff(): bool
    {
        return $this->isPlatformStaff ??= $this->platformStaff()->where('is_active', true)->exists();
    }

    /** @return BelongsToMany<WorkQueue, $this> */
    public function workQueues(): BelongsToMany
    {
        return $this->belongsToMany(WorkQueue::class, 'user_work_queue')
            ->using(UserWorkQueue::class)
            ->withPivot('can_claim', 'is_following')
            ->withTimestamps();
    }
}
