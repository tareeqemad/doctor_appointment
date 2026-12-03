<?php

namespace App\Http\Controllers\Inbox;

use App\Actions\Appointments\AnswerVisitRequest;
use App\Actions\Appointments\OfferOtherTimes;
use App\Actions\Messages\MessagePatient;
use App\Actions\Tasks\TextOpenTimes;
use App\Enums\AppointmentStatus;
use App\Enums\TaskType;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Location;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\Provider;
use App\Models\Task;
use App\Services\TimesToOffer;
use App\Support\Messaging\HowTheyHear;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Answering visit requests from the inbox: approve (one or a selection), decline, or turn down one
 * the clinic's rules approved. A request someone (or the rules) answered a moment ago is not answered
 * twice: each is locked and checked first, and the message says what happened to it.
 */
class VisitRequestController extends Controller
{
    public function approve(Request $request, AnswerVisitRequest $answer): RedirectResponse
    {
        $request->validate([
            'appointments' => ['required', 'array', 'min:1', 'max:200'],
            'appointments.*' => ['string', Rule::exists('appointments', 'ulid')->where('organization_id', tenant_id())],
        ]);

        $approved = 0;
        $alreadyAnswered = [];
        $cantKeep = [];
        $told = [];
        foreach (Appointment::whereIn('ulid', $request->input('appointments'))->pluck('id') as $id) {
            DB::transaction(function () use ($id, $answer, &$approved, &$alreadyAnswered, &$cantKeep, &$told) {
                $visit = Appointment::with('patient')->whereKey($id)->lockForUpdate()->first();
                if ($visit->status !== AppointmentStatus::Requested) {
                    $alreadyAnswered[] = "{$visit->patient->full_name} ({$this->whatHappened($visit)})";

                    return;
                }
                try {
                    $answer->approve($visit);
                    $approved++;
                    $told[] = $visit->patient;
                } catch (ValidationException $refused) {
                    $cantKeep[] = "{$visit->patient->full_name}: ".collect($refused->errors())->flatten()->first();
                }
            });
        }

        $message = collect([
            match ($approved) {
                0 => null,
                1 => 'Approved. '.HowTheyHear::about($told[0], 'with the time', mustReach: true),
                default => $approved.' approved. '.$this->eachTold($told),
            },
            $cantKeep ? 'Not approved: '.implode(' ', $cantKeep) : null,
            $alreadyAnswered ? 'Already answered: '.implode(', ', $alreadyAnswered).'.' : null,
        ])->filter()->implode(' ');

        return back()->with($approved && ! $cantKeep ? 'success' : 'warning', $message);
    }

    /** The times "Offer other times" would text and the very message, as JSON (nothing is sent). */
    public function previewTimes(Appointment $appointment, OfferOtherTimes $offerOtherTimes): JsonResponse
    {
        abort_unless($appointment->status === AppointmentStatus::Requested, 409);
        $times = $offerOtherTimes->suggestions($appointment);

        return response()->json([
            'times' => $times->map(fn (array $time) => [
                'starts_at' => $time['starts_at']->toIso8601String(),
                'provider' => $time['provider']->ulid,
                'location' => $time['location']->ulid,
                'when' => $time['starts_at']->setTimezone($time['location']->timezone)->format('D, M j g:i A'),
                'with' => $time['provider']->full_name,
            ])->values(),
            'message' => $times->isEmpty() ? null : TextOpenTimes::message(Organization::current()->name, $times, '[link]', for: $appointment->patient),   // as they'll read it
        ]);
    }

    /** Answer with the times the front desk kept from the preview instead of "please call" (OfferOtherTimes; declined when there's nothing to offer). */
    public function offerTimes(Request $request, Appointment $appointment, OfferOtherTimes $offerOtherTimes): RedirectResponse
    {
        $input = $request->validate([
            'times' => ['required', 'array', 'min:1', 'max:'.TimesToOffer::COUNT],
            'times.*.provider' => ['required', 'string', Rule::exists('providers', 'ulid')->where('organization_id', tenant_id())],
            'times.*.location' => ['required', 'string', Rule::exists('locations', 'ulid')->where('organization_id', tenant_id())],
            'times.*.starts_at' => ['required', 'date'],
        ]);
        $providers = Provider::whereIn('ulid', collect($input['times'])->pluck('provider'))->get()->keyBy('ulid');
        $locations = Location::whereIn('ulid', collect($input['times'])->pluck('location'))->get()->keyBy('ulid');
        $times = collect($input['times'])->map(fn (array $time) => ['provider' => $providers[$time['provider']], 'location' => $locations[$time['location']], 'starts_at' => CarbonImmutable::parse($time['starts_at'])->utc()]);

        $offered = DB::transaction(function () use ($appointment, $offerOtherTimes, $times) {
            $visit = Appointment::whereKey($appointment->id)->lockForUpdate()->first();

            return $visit->status === AppointmentStatus::Requested ? $offerOtherTimes->handle($visit, times: $times) : null;
        });

        return match ($offered) {
            true => back()->with('success', 'Other times texted. The request is closed; the call-back waits for their pick.'),
            false => back()->with('warning', clinic_words('Nothing to offer (no open times, a move, or no number that takes texts): declined, and the :person is told.')),
            null => back()->with('warning', 'Already answered: '.$this->whatHappened($appointment->refresh()).'.'),
        };
    }

    public function decline(Appointment $appointment, AnswerVisitRequest $answer): RedirectResponse
    {
        $declined = DB::transaction(function () use ($appointment, $answer) {
            $visit = Appointment::whereKey($appointment->id)->lockForUpdate()->first();

            return $visit->status === AppointmentStatus::Requested ? $answer->decline($visit) : null;
        });

        return $declined
            ? back()->with('success', $declined->rescheduled_from_appointment_id ? 'Declined. Their first time stands. '.HowTheyHear::about($declined->loadMissing('patient')->patient, 'saying so', mustReach: true) : 'Declined. '.HowTheyHear::about($declined->loadMissing('patient')->patient, 'asking them to call', mustReach: true))
            : back()->with('warning', 'Already answered: '.$this->whatHappened($appointment->refresh()).'.');
    }

    /** Turn down a visit the clinic's rules approved (reviewed under Approvals → Approved by rules). */
    public function withdraw(Appointment $appointment, AnswerVisitRequest $answer): RedirectResponse
    {
        abort_unless($appointment->auto_approved_because !== null && $appointment->status === AppointmentStatus::Confirmed && $appointment->starts_at->isFuture(), 409);
        $answer->withdraw($appointment);

        return back()->with('success', 'Cancelled. '.HowTheyHear::about($appointment->loadMissing('patient')->patient, 'asking them to call', mustReach: true));
    }

    /**
     * Several approved: how many could be told, and that calls wait for the rest.
     *
     * @param  list<Patient>  $told
     */
    private function eachTold(array $told): string
    {
        $unreached = collect($told)->reject(fn (Patient $patient) => MessagePatient::reaches($patient))->count();

        return match ($unreached) {
            0 => clinic_words('Each :person gets a text or email with the time.'),
            count($told) => 'No text or email reaches them, so calls to them wait in the inbox.',
            default => "{$unreached} can't be reached by text or email: calls to them wait in the inbox. The others get the time.",
        };
    }

    /** What answered it: the request task's resolution ("Declined: no one answered in time"), else the visit's status. */
    private function whatHappened(Appointment $visit): string
    {
        return Task::where('task_type', TaskType::BookingApproval)->where('appointment_id', $visit->id)->latest('id')->value('resolution')
            ?? $visit->status->label();
    }
}
