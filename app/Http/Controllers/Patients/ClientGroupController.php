<?php

namespace App\Http\Controllers\Patients;

use App\Actions\Clients\SeeTogether;
use App\Actions\Clients\StopSeeingTogether;
use App\Enums\ClientGroupKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\Patients\AddClientGroupMemberRequest;
use App\Http\Requests\Patients\StoreClientGroupRequest;
use App\Models\ClientGroup;
use App\Models\Patient;
use Illuminate\Http\RedirectResponse;

/** Couples and families, from a chart: seen together, one more person, no longer seen together. */
class ClientGroupController extends Controller
{
    public function store(StoreClientGroupRequest $request, Patient $patient, SeeTogether $seeTogether): RedirectResponse
    {
        $group = $seeTogether->handle($patient, $request->others(), ClientGroupKind::from($request->validated('kind')));

        return back()->with('success', "{$group->load('members')->name}: sessions together can be booked now.");
    }

    public function addMember(AddClientGroupMemberRequest $request, ClientGroup $clientGroup, SeeTogether $seeTogether): RedirectResponse
    {
        $person = $request->person();
        $seeTogether->add($clientGroup, $person);

        return back()->with('success', "{$person->full_name} added.");
    }

    public function destroy(ClientGroup $clientGroup, StopSeeingTogether $stop): RedirectResponse
    {
        $stop->handle($clientGroup);

        return back()->with('success', "{$clientGroup->load('members')->name}: no longer seen together. Their notes stay.");
    }
}
