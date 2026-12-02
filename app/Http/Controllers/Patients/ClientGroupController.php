<?php

namespace App\Http\Controllers\Patients;

use App\Actions\Audit\RecordAuditEvent;
use App\Actions\Clients\SeeTogether;
use App\Actions\Clients\StopSeeingTogether;
use App\Enums\AppointmentStatus;
use App\Enums\Attendance;
use App\Enums\AuditAction;
use App\Enums\ClientGroupKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\Patients\AddClientGroupMemberRequest;
use App\Http\Requests\Patients\StoreClientGroupRequest;
use App\Models\Appointment;
use App\Models\AppointmentAttendee;
use App\Models\ClientGroup;
use App\Models\Patient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Couples and families: their page (people, sessions together and who came, the notes of those),
 * seen together from a chart, one more person, no longer seen together.
 */
class ClientGroupController extends Controller
{
    private const SESSIONS_SHOWN = 20;

    public function show(Request $request, ClientGroup $clientGroup, RecordAuditEvent $recordAuditEvent): Response
    {
        $clientGroup->load('members.primaryPhone');
        $recordAuditEvent->handle(AuditAction::View, $clientGroup);
        $canWriteNotes = $request->user()->can('notes.write');

        $sessions = fn (bool $ahead) => $clientGroup->appointments()
            ->with('appointmentType', 'provider', 'location', 'attendees.patient', 'note:id,appointment_id,signed_at')
            ->when($ahead, fn ($q) => $q->ahead()->reorder('starts_at'), fn ($q) => $q->where('starts_at', '<', now()))
            ->limit(self::SESSIONS_SHOWN)
            ->get()
            ->map(fn (Appointment $session) => [
                'ulid' => $session->ulid,
                'when' => $session->localStart()->format('D, M j, Y · g:i A'),
                'what' => $session->appointmentType->name,
                'with' => $session->provider->display_name,
                'status' => badge($session->status),
                'absent' => $session->attendees->where('attendance', Attendance::Absent)->map(fn (AppointmentAttendee $a) => $a->patient->first_name)->values(),
                'note' => $canWriteNotes && $session->status === AppointmentStatus::Completed ? ($session->note?->signed_at ? 'signed' : ($session->note ? 'draft' : 'due')) : null,
            ]);

        return Inertia::render('patients/Together', [
            'group' => [
                'ulid' => $clientGroup->ulid,
                'kind' => $clientGroup->kind->label(),
                'name' => $clientGroup->name,
                'ended' => $clientGroup->ended_on?->format('M j, Y'),
                'members' => $clientGroup->members->sortByDesc(fn (Patient $p) => $p->id === $clientGroup->primary_patient_id)->values()->map(fn (Patient $person) => [
                    'ulid' => $person->ulid,
                    'name' => $person->full_name,
                    'detail' => patient_id_line($person),
                    'phone' => $person->primaryPhone?->formatted,
                    'is_main' => $person->id === $clientGroup->primary_patient_id,
                ]),
            ],
            'upcoming' => $sessions(true),
            'past' => $sessions(false),
            'canEdit' => $request->user()->can('patients.edit'),
            'canBook' => $request->user()->can('appointments.book') && $clientGroup->ended_on === null,
        ]);
    }

    public function store(StoreClientGroupRequest $request, Patient $patient, SeeTogether $seeTogether): RedirectResponse
    {
        $group = $seeTogether->handle($patient, $request->others(), ClientGroupKind::from($request->validated('kind')));

        return to_route('client-groups.show', $group)->with('success', "{$group->load('members')->name}: sessions together can be booked now.");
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
