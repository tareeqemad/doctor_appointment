<?php

namespace App\Support\Inbox;

use App\Enums\Actor;
use App\Enums\AppointmentStatus;
use App\Enums\RiskSignal;
use App\Enums\VerificationMethod;
use App\Models\Appointment;
use App\Models\IdentityVerification;
use App\Models\Task;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * The line under each inbox item: the one or two facts that let the front desk act from the list
 * without opening the item. A warning comes first; then what was tried, then who the person is to
 * the clinic (new, returning, their next visit).
 *
 * Built for long lists: the facts come from columns added to the list's own query (see
 * withVisitFacts()) and from relations eager-loaded once per page, never a query per row.
 */
final class InboxContext
{
    /** Never more than this many facts: it's one short line. */
    private const MAX_FACTS = 2;

    public function __construct(private string $timezone) {}

    /**
     * Adds last_visit_at (their latest completed visit) and next_visit_at (their soonest visit still
     * to come) for the patient in `$table`.patient_id. Uses the (organization_id, patient_id,
     * starts_at) index of appointments.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public static function withVisitFacts(Builder $query, string $table): Builder
    {
        $visits = fn () => Appointment::query()->withoutGlobalScope('organization')->from('appointments as visits')
            ->whereColumn('visits.organization_id', "{$table}.organization_id")
            ->whereColumn('visits.patient_id', "{$table}.patient_id");

        return $query
            ->addSelect([
                'last_visit_at' => $visits()->select('visits.starts_at')->where('visits.status', AppointmentStatus::Completed)->orderByDesc('visits.starts_at')->limit(1),
                'next_visit_at' => $visits()->select('visits.starts_at')->whereIn('visits.status', AppointmentStatus::stillToCome())->where('visits.starts_at', '>', now())->orderBy('visits.starts_at')->limit(1),
            ])
            ->withCasts(['last_visit_at' => 'datetime', 'next_visit_at' => 'datetime']);
    }

    /**
     * A visit waiting for approval: is the caller who they booked for, and is this someone the clinic
     * has seen. Needs agentConversation.identityVerifications on the visit; `$lastVisitAt` from
     * withVisitFacts() on the request's task.
     *
     * @return list<array{text: string, tone: ?string}>
     */
    public function forRequest(Appointment $visit, ?CarbonInterface $lastVisitAt): array
    {
        $booked = $this->howBooked($visit);
        $seen = $lastVisitAt ? $this->fact(clinic_words('Returning · last :visit ').$this->day($lastVisitAt)) : $this->fact(clinic_words('New :person'));

        return $this->firstFacts($booked && $booked['tone'] === 'warning' ? [$booked, $seen] : [$seen, $booked]);
    }

    /**
     * A task (a callback, a crisis, an approval handed over): what was tried, and who they are to the
     * clinic. Needs withVisitFacts() and latestAttempt.
     *
     * @return list<array{text: string, tone: ?string}>
     */
    public function forTask(Task $task): array
    {
        $attempt = $task->latestAttempt;

        return $this->firstFacts([
            $attempt ? $this->fact("{$attempt->outcome->label()} {$this->clock($attempt->created_at)}".($task->attempts_count > 1 ? " · {$task->attempts_count} tries" : '')) : null,
            match (true) {
                $task->patient_id === null => $this->fact('Not on file'),
                $task->next_visit_at !== null => $this->fact(clinic_words('Next :visit ').$this->clock($task->next_visit_at)),
                $task->last_visit_at !== null => $this->fact(clinic_words('Last :visit ').$this->day($task->last_visit_at)),
                default => $this->fact(clinic_words('No :visits yet')),
            },
        ]);
    }

    /**
     * Who booked, and how sure we are it was the patient. On a call: a warning when the caller never
     * proved the chart was theirs (their details matched it) or proved it with doubts (risk signals);
     * else how they were confirmed.
     *
     * @return array{text: string, tone: ?string}|null
     */
    private function howBooked(Appointment $visit): ?array
    {
        if ($visit->booked_by_type === Actor::PatientLink) {
            return $this->fact('Booked online');
        }
        if ($visit->booked_by_type !== Actor::Agent) {
            return null;
        }

        $checks = $visit->agentConversation?->identityVerifications
            ->filter(fn (IdentityVerification $check) => $check->is_successful && $check->patient_id === $visit->patient_id) ?? collect();

        if ($checks->isEmpty()) {
            return $this->fact("Caller's details matched this chart; who they are wasn't confirmed", 'warning');
        }
        if ($checks->contains('method', VerificationMethod::SmsCode)) {
            return $this->fact('Confirmed by texted code');
        }

        /** @var RiskSignal|null $signal */
        $signal = $checks->flatMap(fn (IdentityVerification $check) => $check->risk_signals ?? [])->first();

        return $signal ? $this->fact($signal->label(), 'warning') : $this->fact('Booked on a call with Pulse');
    }

    /**
     * @param  list<array{text: string, tone: ?string}|null>  $facts
     * @return list<array{text: string, tone: ?string}>
     */
    private function firstFacts(array $facts): array
    {
        return array_slice(array_values(array_filter($facts)), 0, self::MAX_FACTS);
    }

    /** @return array{text: string, tone: ?string} */
    private function fact(string $text, ?string $tone = null): array
    {
        return ['text' => $text, 'tone' => $tone];
    }

    /** "4:30 PM" today, "Tue 4:30 PM" within the week, "Mar 3, 4:30 PM" further. */
    private function clock(CarbonInterface $at): string
    {
        $local = $at->setTimezone($this->timezone);
        $now = now($this->timezone);

        return $local->format(match (true) {
            $local->isSameDay($now) => 'g:i A',
            abs($local->diffInDays($now)) < 6 => 'D g:i A',
            default => 'M j, g:i A',
        });
    }

    /** "Mar 3"; with the year when it isn't this one. */
    private function day(CarbonInterface $at): string
    {
        $local = $at->setTimezone($this->timezone);

        return $local->format($local->isSameYear(now($this->timezone)) ? 'M j' : 'M j, Y');
    }
}
