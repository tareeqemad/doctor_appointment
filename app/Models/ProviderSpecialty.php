<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Relations\Pivot;

/** A specialty a provider practises, one of their clinic's (provider_specialties). */
class ProviderSpecialty extends Pivot
{
    use BelongsToOrganization, RecordsAuthors;

    protected $table = 'provider_specialties';

    public $incrementing = true;
}
