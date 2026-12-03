<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\Filterable;
use App\Models\Concerns\HasPublicUlid;
use App\Models\Concerns\RecordsAuthors;
use Database\Factories\LocationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A physical clinic site. */
class Location extends Model
{
    /** @use HasFactory<LocationFactory> */
    use BelongsToOrganization, Filterable, HasFactory, HasPublicUlid, RecordsAuthors;

    protected $guarded = ['id'];

    /** A new location starts with the usual office hours (LocationHour::DEFAULT_WEEK); the clinic sets its own on the location. */
    protected static function booted(): void
    {
        static::created(function (Location $location) {
            foreach (LocationHour::DEFAULT_WEEK as $day => [$opens, $closes]) {
                $location->hours()->create(['organization_id' => $location->organization_id, 'day_of_week' => $day, 'opens_at' => $opens, 'closes_at' => $closes]);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsToMany<Provider, $this> */
    public function providers(): BelongsToMany
    {
        return $this->belongsToMany(Provider::class, 'location_provider')->using(LocationProvider::class)->withTimestamps();
    }

    /** @return HasMany<ScheduleTemplate, $this> */
    public function scheduleTemplates(): HasMany
    {
        return $this->hasMany(ScheduleTemplate::class);
    }

    /** @return HasMany<LocationHour, $this> the front desk's hours, one span per open weekday */
    public function hours(): HasMany
    {
        return $this->hasMany(LocationHour::class)->orderBy('day_of_week');
    }

    /** @return HasMany<LocationClosure, $this> */
    public function closures(): HasMany
    {
        return $this->hasMany(LocationClosure::class);
    }

    /** @return HasMany<Appointment, $this> */
    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    /** @return HasMany<WorkQueue, $this> */
    public function workQueues(): HasMany
    {
        return $this->hasMany(WorkQueue::class);
    }

    /** @return HasMany<VisitStage, $this> */
    public function visitStages(): HasMany
    {
        return $this->hasMany(VisitStage::class)->orderBy('sort_order');
    }

    /** @return HasMany<WaitlistEntry, $this> */
    public function waitlistEntries(): HasMany
    {
        return $this->hasMany(WaitlistEntry::class);
    }

    /** @return HasMany<OrganizationPhoneNumber, $this> */
    public function phoneNumbers(): HasMany
    {
        return $this->hasMany(OrganizationPhoneNumber::class);
    }
}
