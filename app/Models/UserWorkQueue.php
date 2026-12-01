<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * A staff member on a work queue: whether they claim its tasks or only follow it.
 * A pivot model so attach() and sync() fill organization_id and the authors like any other row.
 */
class UserWorkQueue extends Pivot
{
    use BelongsToOrganization, RecordsAuthors;

    public $incrementing = true;

    protected $table = 'user_work_queue';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'can_claim' => 'boolean',
            'is_following' => 'boolean',
        ];
    }
}
