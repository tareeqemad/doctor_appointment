<?php

namespace App\Models;

use App\Enums\ReminderKind;
use App\Enums\ReminderStatus;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** When a session's reminder goes out; who it went to is in its recipients. */
class AppointmentReminder extends Model
{
    use BelongsToOrganization, RecordsAuthors;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => ReminderStatus::class,
            'kind' => ReminderKind::class,
            'scheduled_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Appointment, $this> */
    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    /** @return HasMany<AppointmentReminderRecipient, $this> each person it went to, and the message they got */
    public function recipients(): HasMany
    {
        return $this->hasMany(AppointmentReminderRecipient::class);
    }
}
