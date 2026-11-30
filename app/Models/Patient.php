<?php

namespace App\Models;

use App\Enums\PatientStatus;
use App\Enums\SexAtBirth;
use App\Models\Concerns\Filterable;
use Database\Factories\PatientFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Patient extends Model
{
    /** @use HasFactory<PatientFactory> */
    use Filterable, HasFactory, HasUlids, SoftDeletes;

    protected $fillable = [
        'organization_id',
        'mrn',
        'first_name',
        'middle_name',
        'last_name',
        'preferred_name',
        'date_of_birth',
        'sex_at_birth',
        'gender_identity',
        'preferred_language',
        'preferred_contact_channel',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'sex_at_birth' => SexAtBirth::class,
            'status' => PatientStatus::class,
        ];
    }

    /** The ULID column is generated automatically; the numeric id stays internal. */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return HasMany<PatientPhone, $this> */
    public function phones(): HasMany
    {
        return $this->hasMany(PatientPhone::class);
    }

    /** @return HasOne<PatientPhone, $this> */
    public function primaryPhone(): HasOne
    {
        return $this->hasOne(PatientPhone::class)->where('is_primary', true);
    }

    protected function fullName(): Attribute
    {
        return Attribute::get(fn () => "{$this->first_name} {$this->last_name}");
    }

    protected function initials(): Attribute
    {
        return Attribute::get(fn () => mb_strtoupper(mb_substr($this->first_name, 0, 1).mb_substr($this->last_name, 0, 1)));
    }

    protected function age(): Attribute
    {
        return Attribute::get(fn () => $this->date_of_birth?->age);
    }
}
