<?php

namespace App\Actions\Clients;

use App\Enums\ClientGroupKind;
use App\Enums\PatientStatus;
use App\Models\Appointment;
use App\Models\ClientGroup;
use App\Models\Patient;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * People seen together from now on: a new couple or family (with its main contact), or one more
 * person in a group already seen. Each keeps their own chart and individual sessions.
 */
class SeeTogether
{
    /**
     * @param  Collection<int, Patient>  $others  everyone else in it
     *
     * @throws ValidationException when it would name someone twice, someone not seen, or a group already seen
     */
    public function handle(Patient $main, Collection $others, ClientGroupKind $kind): ClientGroup
    {
        $people = $others->prepend($main);
        $this->ensureCanJoin($people);
        if ($people->pluck('id')->unique()->count() < 2 || $people->pluck('id')->unique()->count() !== $people->count()) {
            throw ValidationException::withMessages(['people' => 'Pick at least one other person, each once.']);
        }
        $ids = $people->pluck('id')->sort()->values()->all();
        $alreadySeen = $main->clientGroups()->stillSeen()->with('members:id')->get()
            ->first(fn (ClientGroup $group) => $group->members->pluck('id')->sort()->values()->all() === $ids);
        if ($alreadySeen) {
            throw ValidationException::withMessages(['people' => 'They are already seen together.']);
        }

        return DB::transaction(function () use ($main, $people, $kind) {
            $group = ClientGroup::create(['kind' => $kind, 'primary_patient_id' => $main->id]);
            $group->addPeople($people->pluck('id')->all());

            return $group;
        });
    }

    /** @throws ValidationException when the group has ended, or they're in it already */
    public function add(ClientGroup $group, Patient $person): ClientGroup
    {
        $this->ensureCanJoin(collect([$person]));
        if ($group->ended_on !== null || $group->members()->whereKey($person->id)->exists()) {
            throw ValidationException::withMessages(['person' => $group->ended_on ? 'They are no longer seen together.' : 'Already in it.']);
        }
        DB::transaction(function () use ($group, $person) {
            $group->addPeople([$person->id]);
            // they're expected at the sessions together still ahead, too
            $group->appointments()->ahead()->get()->each(fn (Appointment $session) => $session->attendees()->create(['patient_id' => $person->id]));
        });

        return $group;
    }

    /** @param  Collection<int, Patient>  $people */
    private function ensureCanJoin(Collection $people): void
    {
        if ($people->contains(fn (Patient $person) => $person->status === PatientStatus::Deceased || $person->merged_into_patient_id !== null)) {
            throw ValidationException::withMessages(['people' => clinic_words('Only a :person still on file can be seen with others.')]);
        }
    }
}
