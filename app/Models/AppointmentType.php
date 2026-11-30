<?php

namespace App\Models;

use App\Enums\AppointmentCategory;
use App\Enums\VisitMode;
use App\Models\Concerns\BelongsToOrganization;
use Database\Factories\AppointmentTypeFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** What is booked (new patient visit, follow-up, …). */
class AppointmentType extends Model
{
    /** @use HasFactory<AppointmentTypeFactory> */
    use BelongsToOrganization, HasFactory;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'category' => AppointmentCategory::class,
            'visit_mode' => VisitMode::class,
            'is_new_patient_only' => 'boolean',
            'is_referral_required' => 'boolean',
            'is_prior_auth_required' => 'boolean',
            'is_staff_approval_required' => 'boolean',
            'is_bookable_by_agent' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsToMany<Provider, $this> */
    public function providers(): BelongsToMany
    {
        return $this->belongsToMany(Provider::class)->withPivot('duration_minutes')->withTimestamps();
    }

    /** @return HasMany<VisitReason, $this> */
    public function visitReasons(): HasMany
    {
        return $this->hasMany(VisitReason::class);
    }

    /** @return HasMany<Appointment, $this> */
    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    /** @return BelongsToMany<ScheduleTemplateBlock, $this> */
    public function scheduleTemplateBlocks(): BelongsToMany
    {
        return $this->belongsToMany(ScheduleTemplateBlock::class)->withTimestamps();
    }

    /** Minutes this type takes with a provider: the provider's own duration, otherwise the default. */
    public function durationFor(Provider $provider): int
    {
        return $this->providers()->whereKey($provider->id)->value('duration_minutes') ?? $this->default_duration_minutes;
    }

    /** @return HasMany<SchedulingRule, $this> */
    public function schedulingRules(): HasMany
    {
        return $this->hasMany(SchedulingRule::class);
    }

    /** @return HasMany<FollowUpRequest, $this> */
    public function followUpRequests(): HasMany
    {
        return $this->hasMany(FollowUpRequest::class);
    }

    /** @return HasMany<WaitlistEntry, $this> */
    public function waitlistEntries(): HasMany
    {
        return $this->hasMany(WaitlistEntry::class);
    }

    /** @return HasMany<AgentEscalationRule, $this> */
    public function escalationRules(): HasMany
    {
        return $this->hasMany(AgentEscalationRule::class);
    }
}
