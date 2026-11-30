<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** An intake, consent or questionnaire form. */
class FormTemplate extends Model
{
    use BelongsToOrganization, RecordsAuthors;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'schema' => 'array',
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<FormRequest, $this> */
    public function requests(): HasMany
    {
        return $this->hasMany(FormRequest::class);
    }

    /** @return HasMany<VisitReason, $this> */
    public function visitReasons(): HasMany
    {
        return $this->hasMany(VisitReason::class, 'intake_form_template_id');
    }
}
