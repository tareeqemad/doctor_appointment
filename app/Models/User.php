<?php

namespace App\Models;

use App\Models\Concerns\RecordsAuthors;
// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, RecordsAuthors;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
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

    /** @return BelongsToMany<WorkQueue, $this> */
    public function workQueues(): BelongsToMany
    {
        return $this->belongsToMany(WorkQueue::class, 'user_work_queue')
            ->withPivot('can_claim', 'is_following')
            ->withTimestamps();
    }
}
