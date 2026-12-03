<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\Filterable;
use App\Models\Concerns\HasPublicUlid;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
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

    /** @param  Builder<self>  $query */
    public function scopeOffered(Builder $query): void
    {
        $query->where('is_active', true);
    }
}
