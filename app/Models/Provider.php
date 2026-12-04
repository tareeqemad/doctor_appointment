<?php

namespace App\Models;

use App\Enums\NewPatientPolicy;
use App\Enums\SuperbillShows;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\Filterable;
use App\Models\Concerns\HasPublicUlid;
use App\Models\Concerns\RecordsAuthors;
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
    use BelongsToOrganization, Filterable, HasFactory, HasPublicUlid, RecordsAuthors;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'new_patient_policy' => NewPatientPolicy::class,
            'superbill_shows' => SuperbillShows::class,
            'is_bookable' => 'boolean',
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

    /**
     * A pre-licensed clinician's supervisor (superbills may print theirs).
     *
     * @return BelongsTo<Provider, $this>
     */
    public function supervisor(): BelongsTo
    {
        return $this->belongsTo(Provider::class, 'supervising_provider_id');
    }

    /** @return HasMany<ProviderLicense, $this> */
    public function licenses(): HasMany
    {
        return $this->hasMany(ProviderLicense::class)->orderBy('state');
    }

    /**
     * States the provider may see patients from today (unexpired licenses).
     *
     * @return list<string>
     */
    public function licensedStates(): array
    {
        return $this->licenses()->where(fn ($q) => $q->whereNull('expires_on')->orWhere('expires_on', '>=', today()))->pluck('state')->all();
    }

    /** @return BelongsToMany<Location, $this> */
    public function locations(): BelongsToMany
    {
        return $this->belongsToMany(Location::class, 'location_provider')->using(LocationProvider::class)->withTimestamps();
    }

    /**
     * The specialties they practise, from those their clinic offers (provider_specialties). A sensitive
     * specialty's records are theirs to read (clinical_pkg.visible_specialties).
     *
     * @return BelongsToMany<Specialty, $this>
     */
    public function specialties(): BelongsToMany
    {
        return $this->belongsToMany(Specialty::class, 'provider_specialties')->using(ProviderSpecialty::class)->withPivot('organization_id')->withTimestamps();
    }

    /** Where their working day is told in: their first open location's time zone (their time off is entered in it), else the clinic's. */
    public function timezone(): string
    {
        return $this->locations()->where('locations.is_active', true)->orderBy('locations.id')->value('locations.timezone')
            ?? Organization::whereKey($this->organization_id)->value('timezone');
    }

    /**
     * Types this provider offers; pivot duration_minutes overrides the type default.
     *
     * @return BelongsToMany<AppointmentType, $this>
     */
    public function appointmentTypes(): BelongsToMany
    {
        return $this->belongsToMany(AppointmentType::class)->using(AppointmentTypeProvider::class)->withPivot('duration_minutes')->withTimestamps();
    }

    /**
     * Insurance this provider accepts.
     *
     * @return BelongsToMany<Payer, $this>
     */
    public function payers(): BelongsToMany
    {
        return $this->belongsToMany(Payer::class)->using(PayerProvider::class)->withPivot('location_id', 'is_in_network', 'starts_on', 'ends_on')->withTimestamps();
    }

    /** @return HasMany<ScheduleTemplate, $this> */
    public function scheduleTemplates(): HasMany
    {
        return $this->hasMany(ScheduleTemplate::class);
    }

    /** @return HasMany<ProviderAbsence, $this> */
    public function absences(): HasMany
    {
        return $this->hasMany(ProviderAbsence::class);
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

    /** @return list<array{value: string, label: string}> the active providers for a select, by last name */
    public static function options(): array
    {
        return self::query()->where('is_active', true)->orderBy('last_name')->orderBy('first_name')->get()
            ->map(fn (self $provider) => ['value' => $provider->ulid, 'label' => $provider->display_name])->all();
    }

    /** "Ada Lovelace": in a sentence ("Ada Lovelace is off"), and to patients in texts */
    protected function fullName(): Attribute
    {
        return Attribute::get(fn () => "{$this->first_name} {$this->last_name}");
    }

    /** "Ada Lovelace, MD": wherever staff pick or see a provider (lists, selects, the calendar) */
    protected function displayName(): Attribute
    {
        return Attribute::get(fn () => trim("{$this->first_name} {$this->last_name}".($this->credential_suffix ? ", {$this->credential_suffix}" : '')));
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
