<?php

namespace App\Models;

use App\Enums\Actor;
use App\Enums\TokenPurpose;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A signed link for one appointment, a few texted times, or a form. Never shows clinical data. */
class PatientAccessToken extends Model
{
    use BelongsToOrganization, RecordsAuthors;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'purpose' => TokenPurpose::class,
            'scopes' => 'array',
            'is_step_up_required' => 'boolean',
            'stepped_up_at' => 'datetime',
            'created_by_type' => Actor::class,
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
            'last_used_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /** @return BelongsTo<Appointment, $this> */
    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    /** @return HasMany<SlotOffer, $this> the times texted with this link, soonest first */
    public function slotOffers(): HasMany
    {
        return $this->hasMany(SlotOffer::class)->orderBy('starts_at');
    }

    /** @return BelongsTo<PatientAccessGrant, $this> a portal invitation's grant */
    public function grant(): BelongsTo
    {
        return $this->belongsTo(PatientAccessGrant::class, 'patient_access_grant_id');
    }

    /** @return BelongsTo<FollowUpRequest, $this> */
    public function followUpRequest(): BelongsTo
    {
        return $this->belongsTo(FollowUpRequest::class);
    }
}
