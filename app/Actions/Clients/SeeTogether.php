<?php

namespace App\Actions\Clients;

use App\Enums\ClientGroupKind;
use App\Enums\PatientStatus;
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
        if ($kind === ClientGroupKind::Couple && $people->count() !== 2) {
            throw ValidationException::withMessages(['people' => 'A couple is two people: start a family for more.']);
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

    /**
     * One more person in a group still seen (a family grows; never a third in a couple). The database
     * puts them in the group's sessions ahead, with the group locked so a session booked meanwhile has them too.
     *
     * @throws ValidationException when the group has ended or is a couple, or they're in it already
     */
    public function add(ClientGroup $group, Patient $person): ClientGroup
    {
        $this->ensureCanJoin(collect([$person]));

        return DB::transaction(function () use ($group, $person) {
            $group = ClientGroup::whereKey($group->id)->lockForUpdate()->firstOrFail();
            match (true) {
                $group->ended_on !== null => throw ValidationException::withMessages(['person' => 'They are no longer seen together.']),
                $group->kind === ClientGroupKind::Couple => throw ValidationException::withMessages(['person' => 'A couple is two people: start a family instead.']),
                $group->members()->whereKey($person->id)->exists() => throw ValidationException::withMessages(['person' => 'Already in it.']),
                default => $group->addPeople([$person->id]),
            };

            return $group;
        });
    }

    /** @param  Collection<int, Patient>  $people */
    private function ensureCanJoin(Collection $people): void
    {
        if ($people->contains(fn (Patient $person) => $person->status === PatientStatus::Deceased || $person->merged_into_patient_id !== null)) {
            throw ValidationException::withMessages(['people' => clinic_words('Only a :person still on file can be seen with others.')]);
        }
    }
}
