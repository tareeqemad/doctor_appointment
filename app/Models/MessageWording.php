<?php

namespace App\Models;

use App\Enums\MessageKind;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuditTrail;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Model;

/** A clinic's own words for one client message, in place of the platform's suggestion (MessageWords). */
class MessageWording extends Model
{
    use BelongsToOrganization, RecordsAuditTrail, RecordsAuthors;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'kind' => MessageKind::class,
        ];
    }
}
