<?php

namespace App\Models;

use App\Enums\FormRequestStatus;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A form sent to a patient, and the answers. */
class FormRequest extends Model
{
    use BelongsToOrganization, RecordsAuthors;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => FormRequestStatus::class,
            'answers' => 'encrypted:array',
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

    /** @return BelongsTo<PatientAccessToken, $this> */
    public function accessToken(): BelongsTo
    {
        return $this->belongsTo(PatientAccessToken::class, 'patient_access_token_id');
    }
}
