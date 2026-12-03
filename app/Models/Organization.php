<?php

namespace App\Models;

use App\Enums\SubscriptionStatus;
use App\Models\Concerns\Filterable;
use App\Models\Concerns\HasPublicUlid;
use App\Models\Concerns\RecordsAuthors;
use Database\Factories\OrganizationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** The tenant: one clinic or clinic group. */
class Organization extends Model
{
    /** @use HasFactory<OrganizationFactory> */
    use Filterable, HasFactory, HasPublicUlid, RecordsAuthors;

    protected $fillable = [
        'name',
        'legal_name',
        'npi',
        'ein',
        'timezone',
        'is_active',
    ];

    /** The clinic the request is working in (TenantContext). */
    public static function current(): self
    {
        return self::findOrFail(tenant_id());
    }

    /** @return HasOne<OrganizationSettings, $this> how the clinic works (Settings) */
    public function organizationSettings(): HasOne
    {
        return $this->hasOne(OrganizationSettings::class);
    }

    protected function casts(): array
    {
        return [
            'ein' => 'encrypted',
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<Patient, $this> */
    public function patients(): HasMany
    {
        return $this->hasMany(Patient::class);
    }

    /** @return HasMany<Location, $this> */
    public function locations(): HasMany
    {
        return $this->hasMany(Location::class);
    }

    /** @return HasMany<Provider, $this> */
    public function providers(): HasMany
    {
        return $this->hasMany(Provider::class);
    }

    /** @return HasMany<Appointment, $this> */
    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    /**
     * Staff accounts (pivot: OrganizationUser, with its roles).
     *
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)
            ->using(OrganizationUser::class)
            ->withPivot('id', 'is_active', 'invited_at', 'joined_at')
            ->withTimestamps();
    }

    /**
     * The specialties it offers. Add one with offerSpecialty(); what the code may do depends on features
     * (clinic_has()), never on which specialty this is.
     *
     * @return BelongsToMany<Specialty, $this>
     */
    public function specialties(): BelongsToMany
    {
        return $this->belongsToMany(Specialty::class, 'organization_specialties')->using(OrganizationSpecialty::class)->withPivot('id')->withTimestamps();
    }

    /** Starts offering a specialty (by code); offering it twice changes nothing. */
    public function offerSpecialty(string $code): void
    {
        $this->specialties()->syncWithPivotValues([Specialty::idFor($code)], ['organization_id' => $this->id], detaching: false);
    }

    /** @return HasMany<Role, $this> */
    public function roles(): HasMany
    {
        return $this->hasMany(Role::class);
    }

    /** @return HasMany<Subscription, $this> */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    /**
     * The subscription that is not cancelled (at most one, enforced by subscriptions_one_current).
     *
     * @return HasOne<Subscription, $this>
     */
    public function currentSubscription(): HasOne
    {
        return $this->hasOne(Subscription::class)->where('status', '<>', SubscriptionStatus::Cancelled);
    }

    /**
     * The newest subscription, cancelled or not: what the platform console shows.
     *
     * @return HasOne<Subscription, $this>
     */
    public function latestSubscription(): HasOne
    {
        return $this->hasOne(Subscription::class)->latestOfMany();
    }

    /** @return HasMany<UsageRecord, $this> */
    public function usageRecords(): HasMany
    {
        return $this->hasMany(UsageRecord::class);
    }
}
