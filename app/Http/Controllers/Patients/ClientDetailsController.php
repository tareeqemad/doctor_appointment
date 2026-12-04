<?php

namespace App\Http\Controllers\Patients;

use App\Actions\Audit\RecordAuditEvent;
use App\Actions\Patients\SaveClient;
use App\Actions\Portal\InviteToPortal;
use App\Enums\AuditAction;
use App\Enums\Feature;
use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Patients\SaveClientRequest;
use App\Models\Patient;
use App\Support\BlindIndex;
use App\Support\Patients\ClientForm;
use App\Support\Patients\PossibleDuplicates;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * A client's details, entered by staff: a new chart (after a look for one they may already have), or
 * changes to theirs.
 */
class ClientDetailsController extends Controller
{
    /** A new client: not made while they may already have a chart, unless staff looked and said it's someone else. */
    public function store(SaveClientRequest $request, SaveClient $save, InviteToPortal $invite): RedirectResponse
    {
        if (! $request->boolean('confirm_new') && ($matches = $this->possibleCharts($request->validated()))->isNotEmpty()) {
            throw ValidationException::withMessages(['confirm_new' => clinic_words('They may already have a chart: ').$matches->map(fn (Patient $chart) => $chart->full_name.($chart->date_of_birth ? ", born {$chart->date_of_birth->format('m/d/Y')}" : ''))->join('; ').'.']);
        }

        $patient = $save->handle(null, $request->validated());
        // invited with only a name and an email: they fill in the rest themselves (the chart says so until they have)
        $invited = $request->boolean('invite') && clinic_has(Feature::ClientPortal);
        if ($invited) {
            $invite->handle($patient);
        }
        $ready = $invited ? "{$patient->full_name}'s chart is ready, and their portal invitation is on its way." : "{$patient->full_name}'s chart is ready.";

        // "Create and book": straight on to their first session, with them picked
        if ($request->input('then') === 'book' && $request->user()->can(Permission::AppointmentsBook->value)) {
            return to_route('appointments.calendar', ['view' => 'week', 'book' => $patient->ulid])->with('success', "{$ready} Pick a time for their first session.");
        }

        return to_route('patients.show', $patient->ulid)->with('success', $ready);
    }

    /** Changes as entered, unless someone else changed the details since the form opened: theirs aren't undone. */
    public function update(SaveClientRequest $request, Patient $patient, SaveClient $save): RedirectResponse
    {
        if (! hash_equals(ClientForm::fingerprint($patient), (string) $request->input('version'))) {
            throw ValidationException::withMessages(['version' => 'Someone else changed these details while you had them open. Close this and open it again to see theirs, then make your change.']);
        }
        $save->handle($patient, $request->validated());

        return to_route('patients.show', $patient->ulid)->with('success', 'Details saved.');
    }

    /** While a new client is typed in: the charts they may already have (same date of birth, and the same last name or a phone in common). */
    public function matches(Request $request, RecordAuditEvent $recordAuditEvent): JsonResponse
    {
        $details = $request->validate([
            'last_name' => ['required', 'string', 'max:100'],
            'date_of_birth' => ['required', 'date_format:Y-m-d'],
            'phones' => ['array', 'max:4'],
            'phones.*' => ['nullable', 'string', 'max:30'],
        ]);

        $recordAuditEvent->handle(AuditAction::Search, changes: ['filters' => array_keys($details)]);   // a look through charts by name and birth date, as the header search is

        return response()->json($this->possibleCharts($details)->map(fn (Patient $chart) => [
            'ulid' => $chart->ulid,
            'name' => $chart->full_name,
            'born' => $chart->date_of_birth?->format('m/d/Y'),
            'status' => badge($chart->status),
        ]));
    }

    /**
     * The same date of birth and last name or phone; without a date of birth (invited to the portal), the same email.
     *
     * @param  array<string, mixed>  $details
     */
    private function possibleCharts(array $details): Collection
    {
        if (blank($details['date_of_birth'] ?? null)) {
            return filled($details['email'] ?? null)
                ? Patient::whereNull('merged_into_patient_id')->whereHas('emails', fn ($query) => $query->where('email_hash', BlindIndex::email($details['email'])))->limit(5)->get()
                : collect();
        }

        $numbers = collect($details['phones'] ?? [])->map(fn ($phone) => is_array($phone) ? ($phone['number'] ?? null) : $phone)
            ->filter(fn (?string $number) => $number !== null && strlen((string) preg_replace('/\D/', '', $number)) >= 10);

        return PossibleDuplicates::of($details['date_of_birth'], $details['last_name'], $numbers->map(fn (string $number) => BlindIndex::phone($number))->values()->all());
    }
}
