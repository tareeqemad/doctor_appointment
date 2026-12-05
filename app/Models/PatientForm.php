<?php

namespace App\Models;

use App\Enums\PatientFormStatus;
use App\Enums\Signer;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\HasPublicUlid;
use App\Models\Concerns\RecordsAuditTrail;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** A form sent to one person, and what they answered and signed (sealed once done: SubmitForm). */
class PatientForm extends Model
{
    use BelongsToOrganization, HasPublicUlid, RecordsAuditTrail, RecordsAuthors;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => PatientFormStatus::class,
            'answers' => 'encrypted:array',
            'signed_name' => 'encrypted',
            'signed_as' => Signer::class,
            'signature' => 'encrypted',
            'completed_at' => 'datetime',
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

    /** @return BelongsTo<FormTemplate, $this> */
    public function template(): BelongsTo
    {
        return $this->belongsTo(FormTemplate::class, 'form_template_id');
    }

    /** @return BelongsTo<FormTemplateVersion, $this> what it asked, as it was when sent */
    public function version(): BelongsTo
    {
        return $this->belongsTo(FormTemplateVersion::class, 'form_template_version_id');
    }

    /** @return HasOne<PatientMeasureScore, $this> its score, when it is a measure completed (clinical: its clinicians read it) */
    public function score(): HasOne
    {
        return $this->hasOne(PatientMeasureScore::class);
    }

    /**
     * One of the link's person's own forms still to fill in.
     *
     * @param  Builder<self>  $query
     */
    public function scopeToFillIn(Builder $query, int $patientId, string $ulid): void
    {
        $query->with('version', 'template')->where('ulid', $ulid)->where('patient_id', $patientId)->open();
    }

    /** @param  Builder<self>  $query */
    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', PatientFormStatus::open());
    }
}
