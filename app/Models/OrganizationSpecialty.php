<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Relations\Pivot;

/** A specialty a clinic offers (organization_specialties). */
class OrganizationSpecialty extends Pivot
{
    use BelongsToOrganization, RecordsAuthors;

    protected $table = 'organization_specialties';

    public $incrementing = true;
}
