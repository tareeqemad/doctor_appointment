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

    /** Statuses of a task still to be done. */
    public const OPEN_STATUSES = [TaskStatus::Open, TaskStatus::Claimed, TaskStatus::Waiting];

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::updated(function (Task $task) {
            if ($task->wasChanged('status') && in_array($task->status, [TaskStatus::Done, TaskStatus::Cancelled], true)) {
                $task->closeOpenOffers();
            }
        });
    }

    protected function casts(): array
    {
        return [
            'task_type' => TaskType::class,
            'status' => TaskStatus::class,
            'priority' => TaskPriority::class,
            'created_by_type' => Actor::class,
            'due_at' => 'datetime',
            'escalated_at' => 'datetime',
            'escalation_texted_at' => 'datetime',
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

    /** @return HasMany<PatientMessage, $this> the texts of this task: the patient's, and a person's replies (oldest first) */
    public function texts(): HasMany
    {
        return $this->hasMany(PatientMessage::class)->orderBy('id');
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

    /** @return HasOne<TaskAttempt, $this> the most recent try at reaching the person */
    public function latestAttempt(): HasOne
    {
        return $this->hasOne(TaskAttempt::class)->latestOfMany();
    }

    /** @return HasMany<IdentityVerification, $this> checks the front desk made on this callback (texted codes) */
    public function identityVerifications(): HasMany
    {
        return $this->hasMany(IdentityVerification::class);
    }

    /** @return HasOne<SlotOffer, $this> one time of the latest texted offer (its link tells how it's going) */
    public function latestSlotOffer(): HasOne
    {
        return $this->hasOne(SlotOffer::class)->latestOfMany();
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

    /**
     * Stop this task's texted-times links that nothing was picked from: their times free up for
     * others. Done when a new offer replaces them and whenever the task is closed another way
     * (the front desk booked by phone, sorted it out, gave up).
     */
    public function closeOpenOffers(): void
    {
        PatientAccessToken::query()
            ->whereIn('id', $this->slotOffers()->select('patient_access_token_id'))
            ->whereNull('revoked_at')
            ->whereDoesntHave('slotOffers', fn ($q) => $q->whereNotNull('appointment_id'))
            ->update(['revoked_at' => now()]);
    }

    /** Tasks someone still has to finish. */
    /** Still to be done: open, claimed or waiting (the same as scopeOpen). */
    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', self::OPEN_STATUSES);
    }

    /** Open tasks this person can call about now: not someone else's, not waiting for a later try, not a visit request (answered, not called). */
    public function scopeReadyFor(Builder $query, User $user): Builder
    {
        return $query->open()
            ->where('task_type', '<>', TaskType::BookingApproval)
            ->where(fn (Builder $q) => $q->whereNull('claimed_by_user_id')->orWhere('claimed_by_user_id', $user->id))
            ->where(fn (Builder $q) => $q->where('status', '<>', TaskStatus::Waiting)->orWhere('due_at', '<=', now()));
    }

    /** Stat first, then high, normal, low. */
    public function scopeMostUrgentFirst(Builder $query): Builder
    {
        return $query->orderByRaw("CASE priority WHEN 'stat' THEN 0 WHEN 'high' THEN 1 WHEN 'normal' THEN 2 ELSE 3 END");
    }
}
