<?php

namespace App\Http\Controllers\Patients;

use App\Actions\Audit\RecordAuditEvent;
use App\Enums\AppointmentStatus;
use App\Enums\AuditAction;
use App\Enums\ClientStage;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\ClinicSettings;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\Task;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Clients → Journey: the clinic's clients by stage (ClientStage: new inquiries to ended care), so no
 * one who reached out or drifted off is forgotten, and where new clients come from.
 */
class ClientJourneyController extends Controller
{
    /** Months of new clients counted in "Where clients come from". */
    private const SOURCE_MONTHS = 12;

    /** Days of new clients followed through the funnel (long enough for a first visit and a second). */
    private const FUNNEL_DAYS = 90;

    public function __invoke(Request $request, RecordAuditEvent $recordAuditEvent): Response
    {
        $stage = ClientStage::tryFrom((string) $request->query('stage')) ?? ClientStage::FollowUp;
        $followUpDays = ClinicSettings::current()->follow_up_after_days;
        $zone = Organization::current()->timezone;
        $sources = collect(constants('referral_sources'))->pluck('label', 'value');
        $reasons = collect(constants('ended_care_reasons'));

        $query = $stage->apply(Patient::query(), $followUpDays)
            ->with('latestFollowUp.latestAttempt')
            ->addSelect([
                'patients.*',
                'last_seen_at' => Appointment::query()->select(DB::raw('max(starts_at)'))->whereColumn('patient_id', 'patients.id')->where('status', AppointmentStatus::Completed),
                'next_visit_at' => Appointment::query()->select(DB::raw('min(starts_at)'))->whereColumn('patient_id', 'patients.id')->whereIn('status', AppointmentStatus::blocking())->where('starts_at', '>=', now()),
            ])
            // who needs a hand first: the longest unseen, the soonest first visit, the newest inquiry
            ->when($stage === ClientStage::FollowUp, fn ($q) => $q->orderBy('last_seen_at'))
            ->when($stage === ClientStage::Booked, fn ($q) => $q->orderBy('next_visit_at'))
            ->when(in_array($stage, [ClientStage::Inquiry, ClientStage::InCare], true), fn ($q) => $q->orderByDesc('created_at'))
            ->when($stage === ClientStage::Ended, fn ($q) => $q->orderByDesc('ended_care_on'))
            ->orderBy('id');

        $recordAuditEvent->handle(AuditAction::Search, changes: ['journey' => $stage->value]);
        $date = fn (?string $at) => $at ? CarbonImmutable::parse($at)->setTimezone($zone) : null;

        return Inertia::render('patients/Journey', [
            'stage' => $stage->value,
            'stages' => collect(ClientStage::cases())->map(fn (ClientStage $s) => [
                'value' => $s->value,
                'label' => $s->label(),
                'hint' => $s->hint(),
                'count' => $s->apply(Patient::query(), $followUpDays)->count(),
            ]),
            'followUpDays' => $followUpDays,
            'clients' => Inertia::scroll(fn () => $query->simplePaginate(config('ui.index.per_page'))->through(fn (Patient $client) => [
                'ulid' => $client->ulid,
                'name' => $client->full_name,
                'initials' => $client->initials,
                'mrn' => $client->mrn,
                'source' => $client->referral_source ? ($sources[$client->referral_source] ?? $client->referral_source) : null,
                'last_seen' => $date($client->last_seen_at)?->diffForHumans(),
                'next_visit' => $date($client->next_visit_at)?->format('D, M j · g:i A'),
                'since' => $client->created_at->diffForHumans(),
                'outreach' => $this->outreach($client->latestFollowUp),
                'ended' => $client->ended_care_on?->format('M j, Y'),
                'why' => $client->ended_care_reason ? ($reasons->firstWhere('value', $client->ended_care_reason)['label'] ?? $client->ended_care_reason) : null,
            ]))->matchOn('data.ulid'),
            'canReachOut' => $request->user()->can('tasks.work'),
            'canEndCare' => $request->user()->can('patients.edit'),
            'endedCareReasons' => $reasons,
            'whyTheyLeft' => fn () => $this->whyClientsLeave($reasons),
            'funnel' => fn () => $this->funnel(),
            'cameFrom' => fn () => $this->whereClientsComeFrom($sources),
        ]);
    }

    /**
     * New clients in the last SOURCE_MONTHS months by how they found the clinic, and how many of them
     * were seen at least once (the sources that bring people who actually start).
     *
     * @param  Collection<string, string>  $sources  code => name
     * @return list<array{label: string, value: int, seen: int}>
     */
    private function whereClientsComeFrom(Collection $sources): array
    {
        return Patient::query()
            ->where('created_at', '>=', now()->subMonths(self::SOURCE_MONTHS))
            ->toBase()
            ->selectRaw("referral_source, count(*) as total, count(*) filter (where exists (select 1 from appointments a where a.patient_id = patients.id and a.status = 'completed' and a.deleted_at is null)) as seen")
            ->groupBy('referral_source')
            ->get()
            ->map(fn (object $row) => [
                'label' => $row->referral_source ? ($sources[$row->referral_source] ?? $row->referral_source) : 'Not recorded',
                'value' => (int) $row->total,
                'seen' => (int) $row->seen,
            ])
            ->sortByDesc('value')
            ->values()
            ->all();
    }

    /**
     * Where the clinic's last follow-up with them stands: in the inbox now (and the last try), or how it ended.
     *
     * @return array{open: bool, text: string}|null
     */
    private function outreach(?Task $followUp): ?array
    {
        if ($followUp === null) {
            return null;
        }
        $try = $followUp->latestAttempt;

        return match (true) {
            $followUp->isOpen() => ['open' => true, 'text' => $try ? "In the inbox · {$try->outcome->label()} {$try->created_at->diffForHumans()}" : 'In the inbox'],
            default => ['open' => false, 'text' => ($try?->outcome->label() ?? 'Closed').' · '.($followUp->completed_at ?? $followUp->updated_at)->diffForHumans()],
        };
    }

    /**
     * Why care ended in the last SOURCE_MONTHS months, most common first.
     *
     * @param  Collection<int, array{value: string, label: string}>  $reasons
     * @return list<array{label: string, value: int}>
     */
    private function whyClientsLeave(Collection $reasons): array
    {
        return Patient::query()
            ->where('ended_care_on', '>=', now()->subMonths(self::SOURCE_MONTHS)->toDateString())
            ->toBase()
            ->selectRaw('ended_care_reason, count(*) as total')
            ->groupBy('ended_care_reason')
            ->get()
            ->map(fn (object $row) => ['label' => $reasons->firstWhere('value', $row->ended_care_reason)['label'] ?? $row->ended_care_reason, 'value' => (int) $row->total])
            ->sortByDesc('value')
            ->values()
            ->all();
    }

    /**
     * New clients of the last FUNNEL_DAYS days, step by step: booked a first visit, came to it, came back.
     * Each step counts the clients who got at least that far.
     *
     * @return array{days: int, steps: list<array{label: string, value: int}>}
     */
    private function funnel(): array
    {
        $visits = fn (string $where) => "(select count(*) from appointments a where a.patient_id = patients.id and a.deleted_at is null and {$where})";
        $clients = Patient::query()
            ->where('created_at', '>=', now()->subDays(self::FUNNEL_DAYS))
            ->toBase()
            ->selectRaw($visits("a.status <> 'expired'").' as booked, '.$visits("a.status = 'completed'").' as seen');

        $row = DB::query()->fromSub($clients, 'c')
            ->selectRaw('count(*) as total, count(*) filter (where booked > 0) as booked, count(*) filter (where seen > 0) as came, count(*) filter (where seen > 1) as returned')
            ->first();

        return ['days' => self::FUNNEL_DAYS, 'steps' => [
            ['label' => 'Reached out', 'value' => (int) $row->total],
            ['label' => 'Booked a first visit', 'value' => (int) $row->booked],
            ['label' => 'Came to it', 'value' => (int) $row->came],
            ['label' => 'Came back', 'value' => (int) $row->returned],
        ]];
    }
}
