<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\HasPublicUlid;
use App\Models\Concerns\RecordsAuditTrail;
use App\Models\Concerns\RecordsAuthors;
use Database\Factories\PatientDiagnosisFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A client's diagnosis (ICD-10-CM): made by a provider, current until resolved, one of them primary.
 * A clinical record: the database lets only the specialty's clinicians read it (RowLevelSecurity::clinical).
 */
class PatientDiagnosis extends Model
{
    /** @use HasFactory<PatientDiagnosisFactory> */
    use BelongsToOrganization, HasFactory, HasPublicUlid, RecordsAuditTrail, RecordsAuthors;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
            'diagnosed_on' => 'date',
            'resolved_on' => 'date',
        ];
    }

    /**
     * Not resolved: what a superbill or claim names.
     *
     * @param  Builder<self>  $query
     */
    public function scopeCurrent(Builder $query): Builder
    {
        return $query->whereNull('resolved_on');
    }

    /**
     * The ones in effect on a day: diagnosed by then and not resolved yet. What a session on that day is
     * billed for, read from the dates themselves, so a later change to the chart never rewrites it.
     *
     * @param  Builder<self>  $query
     */
    public function scopeInEffectOn(Builder $query, string $date): Builder
    {
        return $query->where('diagnosed_on', '<=', $date)->where(fn (Builder $open) => $open->whereNull('resolved_on')->orWhere('resolved_on', '>', $date));
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /** @return BelongsTo<DiagnosisCode, $this> */
    public function diagnosisCode(): BelongsTo
    {
        return $this->belongsTo(DiagnosisCode::class);
    }

    /** @return BelongsTo<Provider, $this> */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }
}
