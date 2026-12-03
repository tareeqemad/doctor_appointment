<?php

namespace App\Http\Controllers\Patients;

use App\Actions\Audit\RecordAuditEvent;
use App\Actions\Clients\SeeTogether;
use App\Actions\Clients\StopSeeingTogether;
use App\Enums\Attendance;
use App\Enums\AuditAction;
use App\Enums\NoteState;
use App\Enums\PatientGroupKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\Patients\AddPatientGroupMemberRequest;
use App\Http\Requests\Patients\StorePatientGroupRequest;
use App\Models\Appointment;
use App\Models\AppointmentAttendee;
use App\Models\OrganizationSettings;
use App\Models\Patient;
use App\Models\PatientGroup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Couples and families: their page (people, sessions together and who came, the notes of those),
 * seen together from a chart, one more person, no longer seen together.
 */
class PatientGroupController extends Controller
{
    private const SESSIONS_SHOWN = 20;

    public function show(Request $request, PatientGroup $patientGroup, RecordAuditEvent $recordAuditEvent): Response
    {
        $patientGroup->load('members.primaryPhone');
        $recordAuditEvent->handle(AuditAction::View, $patientGroup);
        $notesFrom = $request->user()->can('notes.write') ? OrganizationSettings::current()->notes_from : null;   // notes only for whoever writes them

        $sessions = fn (bool $ahead) => $patientGroup->appointments()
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
                'note' => $notesFrom && ($state = NoteState::of($session, $notesFrom)) ? badge($state) : null,
            ]);

        return Inertia::render('patients/Together', [
            'group' => [
                'ulid' => $patientGroup->ulid,
                'kind' => $patientGroup->kind->label(),
                'name' => $patientGroup->name,
                'ended' => $patientGroup->ended_on?->format('M j, Y'),
                'members' => $patientGroup->peopleInOrder()->map(fn (Patient $person) => [
                    'ulid' => $person->ulid,
                    'name' => $person->full_name,
                    'detail' => patient_id_line($person),
                    'phone' => $person->primaryPhone?->formatted,
                    'is_main' => $person->id === $patientGroup->primary_patient_id,
                ]),
            ],
            'upcoming' => $sessions(true),
            'past' => $sessions(false),
            'canEdit' => $request->user()->can('patients.edit'),
            'canBook' => $request->user()->can('appointments.book') && $patientGroup->ended_on === null,
        ]);
    }

    public function store(StorePatientGroupRequest $request, Patient $patient, SeeTogether $seeTogether): RedirectResponse
    {
        $group = $seeTogether->handle($patient, $request->others(), PatientGroupKind::from($request->validated('kind')));

        return to_route('patients.together.show', $group)->with('success', "{$group->load('members')->name}: sessions together can be booked now.");
    }

    public function addMember(AddPatientGroupMemberRequest $request, PatientGroup $patientGroup, SeeTogether $seeTogether): RedirectResponse
    {
        $person = $request->person();
        $seeTogether->add($patientGroup, $person);

        return back()->with('success', "{$person->full_name} added.");
    }

    public function destroy(PatientGroup $patientGroup, StopSeeingTogether $stop): RedirectResponse
    {
        $stop->handle($patientGroup);

        return back()->with('success', "{$patientGroup->load('members')->name}: no longer seen together. Their notes stay.");
    }
}
