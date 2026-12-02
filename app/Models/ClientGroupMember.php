<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Relations\Pivot;

/** One person in a couple or family (client_groups). */
class ClientGroupMember extends Pivot
{
    use BelongsToOrganization, RecordsAuthors;

    protected $table = 'client_group_members';

    public $incrementing = true;
}
