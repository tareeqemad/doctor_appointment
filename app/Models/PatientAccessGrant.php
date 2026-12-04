<?php

namespace App\Models;

use App\Enums\GrantRelationship;
use App\Enums\GrantStatus;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\HasPublicUlid;
use App\Models\Concerns\RecordsAuditTrail;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A portal account's way into one chart at this clinic (see the patient_access_grants migration). */
class PatientAccessGrant extends Model
{
    use BelongsToOrganization, HasPublicUlid, RecordsAuditTrail, RecordsAuthors;

    protected $guarded = ['id'];

    protected $attributes = ['relationship' => 'self', 'status' => 'invited'];

    protected function casts(): array
    {
        return [
            'relationship' => GrantRelationship::class,
            'status' => GrantStatus::class,
            'invited_at' => 'datetime',
            'accepted_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /** @return BelongsTo<PatientAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(PatientAccount::class, 'patient_account_id');
    }

    /** @return BelongsTo<PatientEmail, $this> the address on the chart the invitation went to */
    public function email(): BelongsTo
    {
        return $this->belongsTo(PatientEmail::class, 'patient_email_id');
    }

    /** @return HasMany<PatientAccessToken, $this> its invitation links */
    public function invitations(): HasMany
    {
        return $this->hasMany(PatientAccessToken::class);
    }

    /** @param  Builder<self>  $query */
    public function scopeLive(Builder $query): void
    {
        $query->where('status', '<>', GrantStatus::Revoked);
    }
}
