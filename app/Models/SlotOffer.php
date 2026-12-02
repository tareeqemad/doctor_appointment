<?php

namespace App\Models;

use App\Enums\VisitMode;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\HappensAtALocation;
use App\Models\Concerns\HasPublicUlid;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One time texted to a patient instead of a callback; the one they pick gets its visit. */
class SlotOffer extends Model
{
    use BelongsToOrganization, HappensAtALocation, HasPublicUlid, RecordsAuthors;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'visit_mode' => VisitMode::class,
            'starts_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<PatientAccessToken, $this> */
    public function link(): BelongsTo
    {
        return $this->belongsTo(PatientAccessToken::class, 'patient_access_token_id');
    }

    /** @return BelongsTo<Task, $this> */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    /** @return BelongsTo<AppointmentType, $this> */
    public function appointmentType(): BelongsTo
    {
        return $this->belongsTo(AppointmentType::class);
    }

    /** @return BelongsTo<Provider, $this> */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }

    /** @return BelongsTo<Location, $this> */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /** @return BelongsTo<Appointment, $this> */
    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }
}
