<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * A payer a provider takes, optionally at one location and for a period.
 * A pivot model so attach() and sync() fill organization_id and the authors like any other row.
 */
class PayerProvider extends Pivot
{
    use BelongsToOrganization, RecordsAuthors;

    public $incrementing = true;

    protected $table = 'payer_provider';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_in_network' => 'boolean',
            'starts_on' => 'date',
            'ends_on' => 'date',
        ];
    }
}
