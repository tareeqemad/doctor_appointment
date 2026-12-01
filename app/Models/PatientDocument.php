<?php

namespace App\Models;

use App\Enums\DocumentCategory;
use App\Enums\DocumentSource;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\HasPublicUlid;
use App\Models\Concerns\RecordsAuditTrail;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A file in the patient record (stored in encrypted object storage). */
class PatientDocument extends Model
{
    use BelongsToOrganization, HasPublicUlid, RecordsAuditTrail, RecordsAuthors, SoftDeletes;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'source' => DocumentSource::class,
            'category' => DocumentCategory::class,
            'is_patient_visible' => 'boolean',
            'released_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }
}
