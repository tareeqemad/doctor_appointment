<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * A provider who works at a location.
 * A pivot model so attach() and sync() fill organization_id and the authors like any other row.
 */
class LocationProvider extends Pivot
{
    use BelongsToOrganization, RecordsAuthors;

    public $incrementing = true;

    protected $table = 'location_provider';

    protected $guarded = ['id'];
}
