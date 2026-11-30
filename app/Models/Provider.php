<?php

namespace App\Models;

use App\Enums\NewPatientPolicy;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\HasPublicUlid;
use Database\Factories\ProviderFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A clinician who sees patients (never a vendor). */
class Provider extends Model
{
    /** @use HasFactory<ProviderFactory> */
    use BelongsToOrganization, HasFactory, HasPublicUlid;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'accepts_new_patients_from' => NewPatientPolicy::class,
            'is_bookable' => 'boolean',
            'is_accepting_new_patients' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * NULL when the provider never logs in.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsToMany<Location, $this> */
    public function locations(): BelongsToMany
    {
        return $this->belongsToMany(Location::class, 'location_provider')->withTimestamps();
    }

    /**
     * Types this provider offers; pivot duration_minutes overrides the type default.
     *
     * @return BelongsToMany<AppointmentType, $this>
     */
    public function appointmentTypes(): BelongsToMany
    {
        return $this->belongsToMany(AppointmentType::class)->withPivot('duration_minutes')->withTimestamps();
    }

    /**
     * Insurance this provider accepts.
     *
     * @return BelongsToMany<Payer, $this>
     */
    public function payers(): BelongsToMany
    {
        return $this->belongsToMany(Payer::class)->withPivot('location_id', 'is_in_network', 'starts_on', 'ends_on')->withTimestamps();
    }

    /** @return HasMany<ScheduleTemplate, $this> */
    public function scheduleTemplates(): HasMany
    {
        return $this->hasMany(ScheduleTemplate::class);
    }

    /** @return HasMany<ProviderTimeOff, $this> */
    public function timeOff(): HasMany
    {
        return $this->hasMany(ProviderTimeOff::class);
    }

    /** @return HasMany<SchedulingRule, $this> */
    public function schedulingRules(): HasMany
    {
        return $this->hasMany(SchedulingRule::class);
    }

    /** @return HasMany<Appointment, $this> */
    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    /** @return HasMany<Patient, $this> */
    public function primaryPatients(): HasMany
    {
        return $this->hasMany(Patient::class, 'primary_provider_id');
    }

    /** "Ada Lovelace, MD" */
    protected function displayName(): Attribute
    {
        return Attribute::get(fn () => trim("{$this->first_name} {$this->last_name}".($this->credentials ? ", {$this->credentials}" : '')));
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
}
