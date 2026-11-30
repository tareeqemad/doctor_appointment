<?php

namespace App\Models;

use App\Enums\FollowUpSource;
use App\Enums\FollowUpStatus;
use App\Enums\Urgency;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** "Come back in 3 months" that is not booked yet (recall). */
class FollowUpRequest extends Model
{
    use BelongsToOrganization, RecordsAuthors;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'urgency' => Urgency::class,
            'source' => FollowUpSource::class,
            'status' => FollowUpStatus::class,
            'due_on' => 'date',
            'window_starts_on' => 'date',
            'window_ends_on' => 'date',
            'can_patient_self_schedule' => 'boolean',
            'is_offerable_by_agent' => 'boolean',
        ];
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /** @return BelongsTo<Provider, $this> */
    public function orderingProvider(): BelongsTo
    {
        return $this->belongsTo(Provider::class, 'ordering_provider_id');
    }

    /**
     * NULL = anyone on the care team.
     *
     * @return BelongsTo<Provider, $this>
     */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }

    /** @return BelongsTo<AppointmentType, $this> */
    public function appointmentType(): BelongsTo
    {
        return $this->belongsTo(AppointmentType::class);
    }

    /** @return BelongsTo<VisitReason, $this> */
    public function visitReason(): BelongsTo
    {
        return $this->belongsTo(VisitReason::class);
    }

    /**
     * The visit that fulfilled it.
     *
     * @return BelongsTo<Appointment, $this>
     */
    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    /** @return HasMany<FollowUpOutreachAttempt, $this> */
    public function outreachAttempts(): HasMany
    {
        return $this->hasMany(FollowUpOutreachAttempt::class);
    }

    /** Requests still waiting for a booking. */
    public function scopeOutstanding(Builder $query): Builder
    {
        return $query->whereIn('status', [FollowUpStatus::Open, FollowUpStatus::Contacted]);
    }
}
