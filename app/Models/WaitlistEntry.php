<?php

namespace App\Models;

use App\Enums\WaitlistStatus;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A patient who wants an earlier or any slot. */
class WaitlistEntry extends Model
{
    use BelongsToOrganization, RecordsAuthors;

    protected $table = 'waitlist_entries';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'earliest_on' => 'date',
            'latest_on' => 'date',
            'preferred_days' => 'array',
            'status' => WaitlistStatus::class,
        ];
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /** @return BelongsTo<AppointmentType, $this> */
    public function appointmentType(): BelongsTo
    {
        return $this->belongsTo(AppointmentType::class);
    }

    /**
     * NULL = any provider.
     *
     * @return BelongsTo<Provider, $this>
     */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }

    /** @return BelongsTo<Location, $this> */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /**
     * The later appointment they want to move up from.
     *
     * @return BelongsTo<Appointment, $this>
     */
    public function currentAppointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class, 'current_appointment_id');
    }

    /** @return HasMany<WaitlistOffer, $this> */
    public function offers(): HasMany
    {
        return $this->hasMany(WaitlistOffer::class);
    }
}
