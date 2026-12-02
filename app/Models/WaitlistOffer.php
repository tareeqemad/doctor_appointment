<?php

namespace App\Models;

use App\Enums\Channel;
use App\Enums\OfferResponse;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A freed slot offered to a waiting patient. */
class WaitlistOffer extends Model
{
    use BelongsToOrganization, RecordsAuthors;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'response' => OfferResponse::class,
            'channel' => Channel::class,
            'starts_at' => 'immutable_datetime',
            'expires_at' => 'datetime',
            'responded_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<WaitlistEntry, $this> */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(WaitlistEntry::class, 'waitlist_entry_id');
    }

    /** @return BelongsTo<Provider, $this> */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }

    /** @return BelongsTo<Appointment, $this> */
    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }
}
