<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A shared pool of tasks (Front desk, Triage nurses, …). */
class WorkQueue extends Model
{
    use BelongsToOrganization, RecordsAuthors;

    /** Every clinic has this queue: what Pulse hands over and what needs a person lands here first. */
    public const FRONT_DESK = 'Front desk';

    protected $guarded = ['id'];

    /** The clinic's front-desk queue (the current clinic's, or the one named, for work that names its clinic), made the first time it's needed. */
    public static function frontDesk(?int $organizationId = null): self
    {
        $organizationId ??= tenant_id();

        return self::withoutGlobalScopes()->firstOrCreate(['organization_id' => $organizationId, 'name' => self::FRONT_DESK]);
    }

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Location, $this> */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /**
     * Members by default.
     *
     * @return BelongsTo<Role, $this>
     */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /** @return BelongsToMany<User, $this> */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'user_work_queue')->using(UserWorkQueue::class)->withPivot('can_claim', 'is_following')->withTimestamps();
    }

    /** @return HasMany<Task, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }
}
