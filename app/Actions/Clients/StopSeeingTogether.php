<?php

namespace App\Actions\Clients;

use App\Models\Organization;
use App\Models\PatientGroup;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A couple or family no longer seen together (their charts, sessions and notes stay). Refused while
 * they still have sessions ahead: those are moved or cancelled first, by a person. The group is locked
 * meanwhile, and the database refuses a session for a group that has ended.
 */
class StopSeeingTogether
{
    /** @throws ValidationException when it has ended already or has sessions ahead */
    public function handle(PatientGroup $group): PatientGroup
    {
        return DB::transaction(function () use ($group) {
            $group = PatientGroup::whereKey($group->id)->lockForUpdate()->firstOrFail();
            if ($group->ended_on !== null) {
                throw ValidationException::withMessages(['group' => 'They are no longer seen together already.']);
            }
            $ahead = $group->appointments()->ahead()->count();
            if ($ahead > 0) {
                throw ValidationException::withMessages(['group' => trans_choice('They have :count :visit|They have :count :visits', $ahead).' together ahead: cancel or move them first.']);
            }
            $group->update(['ended_on' => now(Organization::current()->timezone)->toDateString()]);

            return $group;
        });
    }
}
