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
use Illuminate\Database\Eloquent\SoftDeletes;

class Patient extends Model
{
    /** @use HasFactory<PatientFactory> */
    use Filterable, HasFactory, HasUlids, SoftDeletes;

    protected $fillable = [
        'mrn',
        'first_name',
        'last_name',
        'preferred_name',
        'date_of_birth',
        'sex_at_birth',
        'phone',
        'email',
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
