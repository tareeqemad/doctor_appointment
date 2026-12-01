<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\HasPublicUlid;
use App\Models\Concerns\RecordsAuthors;
use Database\Factories\AppointmentSeriesFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Recurring visits booked together (weekly therapy, a course of treatment). The visits themselves are
 * ordinary appointments; the series keeps how they were asked for and whether they were stopped.
 */
class AppointmentSeries extends Model
{
    /** @use HasFactory<AppointmentSeriesFactory> */
    use BelongsToOrganization, HasFactory, HasPublicUlid, RecordsAuthors;

    protected $table = 'appointment_series';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'ended_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /** @return BelongsTo<Provider, $this> */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }

    /** @return HasMany<Appointment, $this> */
    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class)->orderBy('starts_at');
    }
}
