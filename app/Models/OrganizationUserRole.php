<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * A role held by a clinic member, optionally limited to one location.
 * A pivot model so attach() and sync() fill organization_id and the authors like any other row.
 */
class OrganizationUserRole extends Pivot
{
    use BelongsToOrganization, RecordsAuthors;

    public $incrementing = true;

    protected $table = 'organization_user_role';

    protected $guarded = ['id'];
}
