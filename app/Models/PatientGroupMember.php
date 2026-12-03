<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Relations\Pivot;

/** One person in a couple or family (patient_groups). */
class PatientGroupMember extends Pivot
{
    use BelongsToOrganization, RecordsAuthors;

    protected $table = 'patient_group_members';

    public $incrementing = true;
}
