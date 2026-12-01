<?php

namespace App\Models;

use App\Enums\Channel;
use App\Enums\Direction;
use App\Enums\MessageAuthor;
use App\Enums\MessageStatus;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Every SMS / email to or from a patient. Never edited. */
class PatientMessage extends Model
{
    use BelongsToOrganization, RecordsAuthors;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => MessageStatus::class,
            'direction' => Direction::class,
            'channel' => Channel::class,
            'author_type' => MessageAuthor::class,
            'body' => 'encrypted',
            'sent_at' => 'datetime',
            'send_after' => 'datetime',
            'must_reach' => 'boolean',
        ];
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }
}
