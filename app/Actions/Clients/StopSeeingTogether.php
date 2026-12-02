<?php

namespace App\Actions\Clients;

use App\Models\ClientGroup;
use App\Models\Organization;
use Illuminate\Validation\ValidationException;

/**
 * A couple or family no longer seen together (their charts, sessions and notes stay). Refused while
 * they still have sessions ahead: those are moved or cancelled first, by a person.
 */
class StopSeeingTogether
{
    /** @throws ValidationException when they have sessions ahead */
    public function handle(ClientGroup $group): ClientGroup
    {
        $ahead = $group->appointments()->ahead()->count();
        if ($ahead > 0) {
            throw ValidationException::withMessages(['group' => "They have {$ahead} ".($ahead === 1 ? 'session' : 'sessions').' together ahead: cancel or move them first.']);
        }
        $group->update(['ended_on' => now(Organization::current()->timezone)->toDateString()]);

        return $group;
    }
}
