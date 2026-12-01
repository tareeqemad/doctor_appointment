<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\Pivot;

/** Membership of a user in an organization (pivot with its own roles). */
class OrganizationUser extends Pivot
{
    use BelongsToOrganization, RecordsAuthors;

    public $incrementing = true;

    protected $table = 'organization_user';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'invited_at' => 'datetime',
            'joined_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Roles held, each optionally limited to one location (pivot location_id).
     *
     * @return BelongsToMany<Role, $this>
     */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'organization_user_role', 'organization_user_id', 'role_id')->using(OrganizationUserRole::class)->withPivot('location_id')->withTimestamps();
    }
}
