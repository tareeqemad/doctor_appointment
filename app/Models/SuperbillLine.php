<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuthors;
use Database\Factories\SuperbillLineFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One code billed for a session on a superbill, with its modifiers and diagnosis pointers. Written with its superbill, never changed. */
class SuperbillLine extends Model
{
    /** @use HasFactory<SuperbillLineFactory> */
    use BelongsToOrganization, HasFactory, RecordsAuthors;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'service_on' => 'date',
        ];
    }

    /** @return BelongsTo<Superbill, $this> */
    public function superbill(): BelongsTo
    {
        return $this->belongsTo(Superbill::class);
    }

    /** @return BelongsTo<Appointment, $this> */
    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    /** @return HasMany<SuperbillLineModifier, $this> in order */
    public function modifiers(): HasMany
    {
        return $this->hasMany(SuperbillLineModifier::class)->orderBy('position');
    }

    /** @return HasMany<SuperbillLineDiagnosis, $this> in order */
    public function pointers(): HasMany
    {
        return $this->hasMany(SuperbillLineDiagnosis::class)->orderBy('position');
    }

    /** As printed: "95,HJ", or null. */
    public function modifierList(): ?string
    {
        return $this->modifiers->pluck('modifier')->implode(',') ?: null;
    }

    /** As printed: "AB", the letters of the diagnoses it points at. */
    public function pointerLetters(): string
    {
        return $this->pointers->map(fn (SuperbillLineDiagnosis $pointer) => $pointer->diagnosis->letter())->implode('');
    }
}
