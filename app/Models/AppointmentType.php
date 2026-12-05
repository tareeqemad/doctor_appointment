<?php

namespace App\Models;

use App\Enums\AllowedVisitMode;
use App\Enums\AppointmentCategory;
use App\Enums\ApprovalPolicy;
use App\Enums\TypeAudience;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\Filterable;
use App\Models\Concerns\RecordsAuthors;
use Database\Factories\AppointmentTypeFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** What is booked (new patient visit, follow-up, …). */
class AppointmentType extends Model
{
    /** @use HasFactory<AppointmentTypeFactory> */
    use BelongsToOrganization, Filterable, HasFactory, RecordsAuthors;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'category' => AppointmentCategory::class,
            'audience' => TypeAudience::class,
            'allowed_visit_mode' => AllowedVisitMode::class,
            'is_referral_required' => 'boolean',
            'is_prior_auth_required' => 'boolean',
            'approval_policy' => ApprovalPolicy::class,
            'can_agent_book' => 'boolean',
            'can_patient_book' => 'boolean',
            'has_new_patient_forms' => 'boolean',
            'fee_cents' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Types for this session's people: one person's, or a couple's or family's (TypeAudience).
     *
     * @param  Builder<self>  $query
     */
    public function scopeFor(Builder $query, TypeAudience $audience): void
    {
        $query->where('audience', $audience);
    }

    /** The line of care it belongs to: its visits' notes are this specialty's records. @return BelongsTo<Specialty, $this> */
    public function specialty(): BelongsTo
    {
        return $this->belongsTo(Specialty::class);
    }

    /** @return BelongsToMany<Provider, $this> */
    public function providers(): BelongsToMany
    {
        return $this->belongsToMany(Provider::class)->using(AppointmentTypeProvider::class)->withPivot('duration_minutes')->withTimestamps();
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

    /**
     * The clinic's fee for each code its active types are billed as (the first type with a fee), in dollars as
     * typed: what a code's fee starts as when it is added to a session beside the note.
     *
     * @return array<string, string> code => "150.00"
     */
    public static function feesByCode(): array
    {
        return self::query()->where('is_active', true)->whereNotNull('procedure_code')->whereNotNull('fee_cents')->orderBy('id')
            ->get(['procedure_code', 'fee_cents'])->unique('procedure_code')
            ->mapWithKeys(fn (self $type) => [$type->procedure_code => number_format($type->fee_cents / 100, 2, '.', '')])->all();
    }
}
