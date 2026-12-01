<?php

namespace App\Models;

use App\Enums\Actor;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\Filterable;
use App\Models\Concerns\HasPublicUlid;
use App\Models\Concerns\RecordsAuthors;
use Database\Factories\TaskFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** One piece of human work: a handoff, an approval, a callback, … */
class Task extends Model
{
    /** @use HasFactory<TaskFactory> */
    use BelongsToOrganization, Filterable, HasFactory, HasPublicUlid, RecordsAuthors;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'task_type' => TaskType::class,
            'status' => TaskStatus::class,
            'priority' => TaskPriority::class,
            'created_by_type' => Actor::class,
            'due_at' => 'datetime',
            'claimed_at' => 'datetime',
            'completed_at' => 'datetime',
            'callback_phone' => 'encrypted',
        ];
    }

    /** @return BelongsTo<WorkQueue, $this> */
    public function workQueue(): BelongsTo
    {
        return $this->belongsTo(WorkQueue::class);
    }

    /** @return BelongsTo<User, $this> */
    public function assignedTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function claimedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'claimed_by_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function completedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by_user_id');
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /** @return BelongsTo<Appointment, $this> */
    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    /**
     * What the task is about (polymorphic; the organization is checked when the task is created).
     *
     * @return MorphTo<Model, $this>
     */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return HasMany<TaskComment, $this> */
    public function comments(): HasMany
    {
        return $this->hasMany(TaskComment::class)->orderBy('created_at')->orderBy('id');
    }

    /** @return HasOne<AgentHandoff, $this> */
    public function agentHandoff(): HasOne
    {
        return $this->hasOne(AgentHandoff::class)->latestOfMany();
    }

    /**
     * Every Pulse handoff on this task: a caller who called again added theirs to it.
     *
     * @return HasMany<AgentHandoff, $this>
     */
    public function handoffs(): HasMany
    {
        return $this->hasMany(AgentHandoff::class)->orderBy('id');
    }

    /** @return HasMany<TaskAttempt, $this> */
    public function attempts(): HasMany
    {
        return $this->hasMany(TaskAttempt::class)->orderBy('id');
    }

    /** @return HasMany<SlotOffer, $this> times texted instead of calling, soonest first */
    public function slotOffers(): HasMany
    {
        return $this->hasMany(SlotOffer::class)->orderBy('starts_at');
    }

    /** The name the caller gave Pulse most recently (not verified); null when they gave none. Needs handoffs.conversation. */
    public function callerName(): ?string
    {
        return $this->handoffs->sortByDesc('id')->map(fn (AgentHandoff $handoff) => $handoff->conversation?->caller_name)->first(fn (?string $name) => filled($name));
    }

    /** Tasks someone still has to finish. */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', [TaskStatus::Open, TaskStatus::Claimed, TaskStatus::Waiting]);
    }

    /** Open tasks this person can pick up now: not someone else's, and not waiting for a later try. */
    public function scopeReadyFor(Builder $query, User $user): Builder
    {
        return $query->open()
            ->where(fn (Builder $q) => $q->whereNull('claimed_by_user_id')->orWhere('claimed_by_user_id', $user->id))
            ->where(fn (Builder $q) => $q->where('status', '<>', TaskStatus::Waiting)->orWhere('due_at', '<=', now()));
    }

    /** Stat first, then high, normal, low. */
    public function scopeMostUrgentFirst(Builder $query): Builder
    {
        return $query->orderByRaw("CASE priority WHEN 'stat' THEN 0 WHEN 'high' THEN 1 WHEN 'normal' THEN 2 ELSE 3 END");
    }
}
