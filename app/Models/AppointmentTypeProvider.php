<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * A provider who offers an appointment type, with their own length for it.
 * A pivot model so attach() and sync() fill organization_id and the authors like any other row.
 */
class AppointmentTypeProvider extends Pivot
{
    use BelongsToOrganization, RecordsAuthors;

    public $incrementing = true;

    protected $table = 'appointment_type_provider';

    protected $guarded = ['id'];
}
