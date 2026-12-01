<?php

namespace App\Models;

use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A bundle of permissions. organization_id NULL = built-in role every organization can use. */
class Role extends Model
{
    use RecordsAuthors;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'permissions' => 'array',
            'is_system' => 'boolean',
        ];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** Built-in roles plus this organization's own: Role::availableTo($organizationId) */
    public function scopeAvailableTo(Builder $query, ?int $organizationId): Builder
    {
        return $query->where(fn (Builder $q) => $q->whereNull('organization_id')->orWhere('organization_id', $organizationId));
    }

    /** @return HasMany<WorkQueue, $this> */
    public function workQueues(): HasMany
    {
        return $this->hasMany(WorkQueue::class);
    }

    /** @return BelongsToMany<OrganizationUser, $this> */
    public function memberships(): BelongsToMany
    {
        return $this->belongsToMany(OrganizationUser::class, 'organization_user_role', 'role_id', 'organization_user_id')->using(OrganizationUserRole::class)->withPivot('location_id')->withTimestamps();
    }
}
