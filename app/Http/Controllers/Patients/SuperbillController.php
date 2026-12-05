<?php

namespace App\Http\Controllers\Patients;

use App\Actions\Audit\RecordAuditEvent;
use App\Actions\Billing\IssueSuperbill;
use App\Actions\Billing\ShareSuperbill;
use App\Actions\Billing\VoidSuperbill;
use App\Enums\AuditAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Patients\IssueSuperbillRequest;
use App\Http\Requests\Patients\MonthlySuperbillRequest;
use App\Http\Requests\Patients\PrepareSuperbillRequest;
use App\Http\Requests\Patients\VoidSuperbillRequest;
use App\Models\Appointment;
use App\Models\Patient;
use App\Models\PatientDiagnosis;
use App\Models\Provider;
use App\Models\Superbill;
use App\Support\Billing\SuperbillDraft;
use App\Support\Billing\SuperbillPdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * A client's superbills, from their chart: previewed (sessions, what each is billed as, what is missing),
 * issued, downloaded, shared to their portal, voided.
 */
class SuperbillController extends Controller
{
    /** What a superbill would be: the providers with sessions to bill, a period (last month by default), the lines and what is missing. */
    public function preview(PrepareSuperbillRequest $request, Patient $patient): JsonResponse
    {
        $timezone = $patient->organization->timezone;
        $from = $request->filled('from') ? CarbonImmutable::parse($request->input('from'), $timezone) : CarbonImmutable::now($timezone)->subMonthNoOverflow()->startOfMonth();
        $to = $request->filled('to') ? CarbonImmutable::parse($request->input('to'), $timezone) : $from->endOfMonth();

        $eligible = fn () => SuperbillDraft::eligibleSessions($patient);
        $providers = Provider::query()->whereIn('id', $eligible()->select('provider_id'))->orderBy('last_name')->get();
        $provider = $request->provider() ?? $providers->sortByDesc(fn (Provider $one) => $eligible()->where('provider_id', $one->id)->count())->first();

        $inPeriod = $provider === null ? collect() : $eligible()->where('provider_id', $provider->id)
            ->where('starts_at', '>=', $from->startOfDay()->utc())->where('starts_at', '<=', $to->endOfDay()->utc())
            ->with('location')->orderBy('starts_at')->limit(62)->get();
        $chosen = $request->has('sessions') ? $inPeriod->whereIn('ulid', $request->input('sessions', []))->values() : $inPeriod;

        $draft = $provider === null ? null : new SuperbillDraft($patient, $provider, $chosen, $request->changes());
        $letters = collect($draft?->snapshot()['diagnoses'] ?? []);

        return response()->json([
            'providers' => $providers->map(fn (Provider $one) => ['value' => $one->ulid, 'label' => $one->display_name])->values(),
            'provider' => $provider?->ulid,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'sessions' => $inPeriod->map(fn (Appointment $session) => [
                'ulid' => $session->ulid,
                'label' => $session->localStart()->format('D, M j · g:i A'),
                'chosen' => $chosen->contains('id', $session->id),
            ])->values(),
            'lines' => $draft?->lines()->map(fn (array $line) => [
                'key' => $line['key'],
                'session' => $line['appointment']->ulid,
                'date' => $line['appointment']->localStart()->format('M j'),
                'place_of_service' => $line['place_of_service'],
                'procedure_code' => $line['procedure_code'],
                'modifiers' => $line['modifiers'],
                'pointers' => $line['pointers'],
                'diagnoses' => $line['diagnoses']->map(fn (PatientDiagnosis $diagnosis) => $diagnosis->diagnosisCode->code)->all(),
                'minutes' => $line['minutes'],
                'fee_cents' => $line['fee_cents'],
                'paid' => number_format($line['paid_cents'] / 100, 2, '.', ''),
            ])->values() ?? [],
            'diagnoses' => $letters->values(),
            // each session's diagnosis order, set by its provider beside the note: read-only here
            'orders' => $draft?->lines()->unique(fn (array $line) => $line['appointment']->id)->map(fn (array $line) => [
                'date' => $line['appointment']->localStart()->format('M j'),
                'note' => route('notes.edit', $line['appointment']->ulid),
                'pointers' => $line['pointers'],
            ])->values() ?? [],
            'totals' => ['fee_cents' => $draft?->totalFeeCents() ?? 0, 'paid_cents' => $draft?->totalPaidCents() ?? 0],
            'missing' => $draft?->missing() ?? ['No held sessions with a code and a fee to bill yet.'],
            'places' => collect(constants('places_of_service'))->map(fn (array $place) => ['value' => $place['value'], 'label' => "{$place['value']} · {$place['label']}"])->values(),
        ]);
    }

    public function store(IssueSuperbillRequest $request, Patient $patient, IssueSuperbill $issue): RedirectResponse
    {
        $superbill = $issue->handle($patient, $request->provider(), $request->validated('sessions'), $request->changes());

        return back()->with('success', "Superbill {$superbill->number()} issued.");
    }

    /** A superbill each month for this client, or not. */
    public function monthly(MonthlySuperbillRequest $request, Patient $patient): RedirectResponse
    {
        $patient->update(['has_monthly_superbill' => $request->boolean('monthly')]);

        return back()->with('success', $patient->has_monthly_superbill ? 'They\'ll get a superbill each month.' : 'No more monthly superbills for them.');
    }

    /** The PDF, drawn from what it froze when issued. */
    public function pdf(Patient $patient, Superbill $superbill, SuperbillPdf $pdf, RecordAuditEvent $recordAuditEvent): Response
    {
        $recordAuditEvent->handle(AuditAction::Export, $superbill);

        return $pdf->download($superbill);
    }

    public function share(Patient $patient, Superbill $superbill, ShareSuperbill $share): RedirectResponse
    {
        $share->handle($superbill);

        return back()->with('success', "Superbill {$superbill->number()} is in the client's portal; they were emailed that it's there.");
    }

    public function void(VoidSuperbillRequest $request, Patient $patient, Superbill $superbill, VoidSuperbill $void): RedirectResponse
    {
        $void->handle($superbill, $request->validated('reason'));

        return back()->with('success', "Superbill {$superbill->number()} voided. Its sessions can go on a new one.");
    }
}
