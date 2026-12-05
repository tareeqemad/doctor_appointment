<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\Filterable;
use App\Models\Concerns\HasPublicUlid;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A form the clinic sends (an intake questionnaire, a consent or policy to sign). What it asks is in its
 * versions; the latest is what goes out next, the earlier ones stay with the forms that answered them.
 */
class FormTemplate extends Model
{
    use BelongsToOrganization, Filterable, HasPublicUlid, RecordsAuthors;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_for_new_patients' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Measure, $this> the standard questionnaire it is, if it is one: its questions are the platform's */
    public function measure(): BelongsTo
    {
        return $this->belongsTo(Measure::class);
    }

    /** A standard questionnaire's form: the clinic sends it, never edits it. */
    public function isMeasure(): bool
    {
        return $this->measure_id !== null;
    }

    /** What the person reads once they sent it (a questionnaire showed where help is while they answered: CrisisLine). */
    public function doneMessage(): string
    {
        return "Thank you! {$this->name} is done.";
    }

    /** @return HasMany<FormTemplateVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(FormTemplateVersion::class);
    }

    /** @return HasOne<FormTemplateVersion, $this> what goes out next */
    public function latestVersion(): HasOne
    {
        return $this->hasOne(FormTemplateVersion::class)->latestOfMany('version');
    }

    /** @return HasMany<PatientForm, $this> */
    public function forms(): HasMany
    {
        return $this->hasMany(PatientForm::class);
    }

    /** @return HasMany<VisitReason, $this> */
    public function visitReasons(): HasMany
    {
        return $this->hasMany(VisitReason::class, 'intake_form_template_id');
    }

    /** The clinic's own forms (Settings → Forms): not the standard questionnaires, which it sends but never writes. @param  Builder<self>  $query */
    public function scopeOwnForms(Builder $query): void
    {
        $query->whereNull('measure_id');
    }

    /** @param  Builder<self>  $query */
    public function scopeOffered(Builder $query): void
    {
        $query->where('is_active', true);
    }
}
