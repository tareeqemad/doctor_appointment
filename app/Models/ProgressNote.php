<?php

namespace App\Models;

use App\Enums\NoteFormat;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\HasPublicUlid;
use App\Models\Concerns\RecordsAuditTrail;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A visit's progress note: a draft its provider keeps writing, then signed and final (addenda come after). */
class ProgressNote extends Model
{
    use BelongsToOrganization, HasPublicUlid, RecordsAuditTrail, RecordsAuthors;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'format' => NoteFormat::class,
            'content' => 'encrypted:array',
            'signed_at' => 'datetime',
            'ai_drafted' => 'boolean',
        ];
    }

    public function isSigned(): bool
    {
        return $this->signed_at !== null;
    }

    /** @return BelongsTo<Appointment, $this> */
    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /** @return BelongsTo<Provider, $this> */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }

    /** @return BelongsTo<User, $this> */
    public function signedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signed_by_user_id');
    }

    /** @return HasMany<ProgressNoteAddendum, $this> */
    public function addenda(): HasMany
    {
        return $this->hasMany(ProgressNoteAddendum::class)->orderBy('id');
    }
}
