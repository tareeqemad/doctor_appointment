<?php

namespace App\Models;

use App\Models\Concerns\RecordsAuthors;
use App\Support\BlindIndex;
use App\Support\Database\CorePkg;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Collection;

/**
 * A client's sign-in to the client portal (guard `portal`). Not a clinic's row: one account opens every
 * clinic that invited it, each through its own active grant, found by CorePkg::grantsForPatientAccount
 * (RLS hides the grants until a clinic is entered).
 */
class PatientAccount extends Authenticatable
{
    use RecordsAuthors;

    protected $guarded = ['id'];

    protected $hidden = ['password', 'remember_token', 'email_hash'];

    protected function casts(): array
    {
        return [
            'email' => 'encrypted',
            'password' => 'hashed',
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }

    /** @return HasMany<PatientAccountCode, $this> */
    public function codes(): HasMany
    {
        return $this->hasMany(PatientAccountCode::class);
    }

    /** @return HasMany<PatientAccessGrant, $this> inside one clinic only (RLS) */
    public function grants(): HasMany
    {
        return $this->hasMany(PatientAccessGrant::class);
    }

    /** @param  Builder<self>  $query */
    public function scopeWithEmail(Builder $query, string $email): void
    {
        $query->where('email_hash', BlindIndex::accountEmail($email));
    }

    /** @return Collection<int, object{patient_access_grant_id: int, organization_id: int, ulid: string, name: string, patient_id: int}> the clinics it may open, before any is entered */
    public function clinics(): Collection
    {
        return CorePkg::grantsForPatientAccount($this->id);
    }

    public function hasPassword(): bool
    {
        return $this->password !== null;
    }

    /** Stores the address encrypted, lower case, and keeps the blind index (no clinic: the account is everyone's) in sync. */
    protected function email(): Attribute
    {
        return Attribute::set(fn (string $value) => [
            'email' => encrypt(mb_strtolower(trim($value)), false),
            'email_hash' => BlindIndex::accountEmail($value),
        ]);
    }
}
