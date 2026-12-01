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
        'settings',
        'is_active',
    ];

    /** The clinic the request is working in (TenantContext). */
    public static function current(): self
    {
        return self::findOrFail(tenant_id());
    }

    /** Clinic settings (organizations.settings) and their defaults; Settings → Clinic edits them. */
    public const SETTINGS = [
        'slot_step_minutes' => 15,      // booking times start every n minutes
        'late_cancel_hours' => 0,       // a patient cancelling closer than this is a late cancellation (0 = no policy)
        'late_cancel_policy' => null,   // what applies then, as the clinic words it ("$75 fee")
        'reminder_hours' => 24,         // a text this long before each visit (0 = none)
        'urgent_alert_phone' => null,   // a clinician's mobile (E.164): texted at once when Pulse takes a crisis call
        'identity_check' => 'code_when_risky',   // IdentityCheck: what Pulse asks before showing or changing visits
        'show_caller_name' => true,     // show the name an unverified caller gave (and the charts on their number) in the inbox
    ];

    public function setting(string $key): mixed
    {
        return ($this->settings ?? [])[$key] ?? self::SETTINGS[$key];
    }

    protected function casts(): array
    {
        return [
            'ein' => 'encrypted',
            'settings' => 'array',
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
