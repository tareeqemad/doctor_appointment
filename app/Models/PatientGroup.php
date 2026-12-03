<?php

namespace App\Models;

use App\Enums\PatientGroupKind;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\HasPublicUlid;
use App\Models\Concerns\RecordsAuditTrail;
use App\Models\Concerns\RecordsAuthors;
use Database\Factories\PatientGroupFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;

/**
 * A couple or a family seen together. Each person keeps their own chart; the sessions they have
 * together (appointments.patient_group_id) and the notes of those belong to the group, so a
 * partner never reads the other's individual sessions.
 *
 * @property PatientGroupKind $kind
 */
class PatientGroup extends Model
{
    /** @use HasFactory<PatientGroupFactory> */
    use BelongsToOrganization, HasFactory, HasPublicUlid, RecordsAuditTrail, RecordsAuthors;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'kind' => PatientGroupKind::class,
            'ended_on' => 'date',
        ];
    }

    /** @return BelongsTo<Patient, $this> who is texted and billed for the group's sessions */
    public function primaryPatient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'primary_patient_id');
    }

    /** @return BelongsToMany<Patient, $this> */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(Patient::class, 'patient_group_members')
            ->using(PatientGroupMember::class)
            ->withTimestamps()
            ->orderBy('patients.first_name');
    }

    /** @param  list<int>  $patientIds  people (of this clinic) now seen in this group */
    public function addPeople(array $patientIds): void
    {
        $this->members()->attach(array_fill_keys($patientIds, ['organization_id' => $this->organization_id]));
    }

    /** @return HasManyThrough<ProgressNote, Appointment, $this> the notes of their sessions together */
    public function notes(): HasManyThrough
    {
        return $this->hasManyThrough(ProgressNote::class, Appointment::class);
    }

    /** @return HasMany<Appointment, $this> the sessions they have together */
    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class)->orderByDesc('starts_at');
    }

    /** @return HasOne<Appointment, $this> their latest session together (the type they usually book) */
    public function latestSession(): HasOne
    {
        return $this->hasOne(Appointment::class)->latestOfMany('starts_at');
    }

    public function scopeStillSeen(Builder $query): Builder
    {
        return $query->whereNull('ended_on');
    }

    /**
     * "Alex & Sam Rivera" for a couple sharing a last name, "Alex Rivera & Sam Lee" otherwise; a family
     * is named for its main contact: "Rivera family". Load members first.
     */
    protected function name(): Attribute
    {
        return Attribute::get(function (): string {
            $people = $this->peopleInOrder();
            if ($this->kind === PatientGroupKind::Family) {
                return "{$people->first()?->last_name} family";
            }
            $sameName = $people->pluck('last_name')->unique()->count() === 1;

            return $sameName
                ? $people->pluck('first_name')->join(', ', ' & ').' '.$people->first()?->last_name
                : $people->map(fn (Patient $person) => $person->full_name)->join(', ', ' & ');
        });
    }

    /** "A&S" for the calendar's privacy mode. */
    protected function initials(): Attribute
    {
        return Attribute::get(fn (): string => $this->peopleInOrder()->map(fn (Patient $person) => mb_substr($person->first_name, 0, 1))->join('&'));
    }

    /** "Jordan" or "Kai & Sam": the others in it, as one of them reads it ("with Jordan"). Load members first. */
    public function othersThan(Patient $person): string
    {
        return $this->peopleInOrder()->where('id', '<>', $person->id)->pluck('first_name')->join(', ', ' & ');
    }

    /** @return Collection<int, Patient> the main contact first, then the others by first name (members loaded) */
    public function peopleInOrder(): Collection
    {
        return $this->members->sortByDesc(fn (Patient $person) => $person->id === $this->primary_patient_id)->values();
    }
}
