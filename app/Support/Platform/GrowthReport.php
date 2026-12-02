<?php

namespace App\Support\Platform;

use App\Enums\SubscriptionStatus;
use App\Enums\UsageMetric;
use App\Models\Organization;
use App\Models\Subscription;
use App\Models\SubscriptionChange;
use App\Models\UsageRecord;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * How the platform grows, read from every state each subscription was in (subscription_changes, kept
 * by the database): recurring revenue month by month, the share of trials that became paying, and the
 * share of paying clinics that left.
 */
final class GrowthReport
{
    /** Months of recurring revenue shown. */
    public const MONTHS = 12;

    /** Trials that ended within this many months count toward conversion. */
    private const CONVERSION_MONTHS = 12;

    /** Clinics paying this many days ago, and since cancelled or paused, are churn. */
    public const CHURN_DAYS = 30;

    /** @return array{months: list<string>, values: list<int>} recurring revenue (cents) at the end of each month; this month: today */
    public static function revenueByMonth(): array
    {
        $months = collect(range(self::MONTHS - 1, 0))->map(fn (int $ago) => CarbonImmutable::now()->startOfMonth()->subMonths($ago));

        return [
            'months' => $months->map(fn (CarbonImmutable $month) => $month->format('M'))->all(),
            'values' => $months->map(fn (CarbonImmutable $month) => self::statesAt(CarbonImmutable::now()->min($month->endOfMonth()))
                ->sum(fn (SubscriptionChange $state) => $state->monthlyRevenueCents()))->all(),
        ];
    }

    /** @return array{converted: int, ended: int, rate: ?float} trials that ended in the last months, and how many became paying */
    public static function trialConversion(): array
    {
        $since = CarbonImmutable::now()->subMonths(self::CONVERSION_MONTHS);
        $trialed = SubscriptionChange::where('status', SubscriptionStatus::Trialing)->select('subscription_id');
        $outcomes = SubscriptionChange::whereIn('subscription_id', $trialed)->orderBy('changed_at')->orderBy('id')->get(['subscription_id', 'status', 'changed_at'])
            ->groupBy('subscription_id')
            // what a trial became: the first other state after it began
            ->map(fn (Collection $states) => $states->skipUntil(fn ($state) => $state->status === SubscriptionStatus::Trialing)
                ->first(fn ($state) => $state->status !== SubscriptionStatus::Trialing))
            ->filter(fn ($ended) => $ended !== null && $ended->changed_at->greaterThanOrEqualTo($since));
        $converted = $outcomes->filter(fn ($ended) => in_array($ended->status, SubscriptionStatus::paying(), true))->count();

        return ['converted' => $converted, 'ended' => $outcomes->count(), 'rate' => $outcomes->isEmpty() ? null : $converted / $outcomes->count()];
    }

    /** @return array{left: int, paying: int, rate: ?float} clinics paying CHURN_DAYS ago that have since cancelled or paused */
    public static function churn(): array
    {
        $paying = fn (SubscriptionChange $state) => in_array($state->status, SubscriptionStatus::paying(), true);
        $then = self::statesAt(CarbonImmutable::now()->subDays(self::CHURN_DAYS))->filter($paying)->keyBy('subscription_id');
        $now = self::statesAt(CarbonImmutable::now())->keyBy('subscription_id');
        $left = $then->keys()->reject(fn (int $id) => isset($now[$id]) && $paying($now[$id]))->count();

        return ['left' => $left, 'paying' => $then->count(), 'rate' => $then->isEmpty() ? null : $left / $then->count()];
    }

    /**
     * This month so far, per clinic that pays or uses anything: what it pays, what its usage costs Vistora
     * (AI minutes and texts at their unit cost), and what is left. Least left first. Null costs: unset.
     *
     * @return array{costs_known: bool, clinics: list<array{ulid: string, name: string, revenue_cents: int, cost_cents: ?int, margin_cents: ?int}>}
     */
    public static function marginThisMonth(int $shown): array
    {
        $costsKnown = collect(UsageMetric::cases())->every(fn (UsageMetric $metric) => $metric->costCents() !== null);
        $usage = UsageRecord::where('month_starts_on', CarbonImmutable::now()->startOfMonth()->toDateString())->get()->groupBy('organization_id');
        $revenue = Subscription::where('status', '<>', SubscriptionStatus::Cancelled)->with('plan')->get()->keyBy('organization_id');

        $clinics = Organization::whereIn('id', $usage->keys()->merge($revenue->keys())->unique())->get(['id', 'ulid', 'name'])
            ->map(function (Organization $clinic) use ($usage, $revenue, $costsKnown) {
                $paid = $revenue->get($clinic->id)?->monthlyRevenueCents() ?? 0;
                $cost = $costsKnown ? (int) round(($usage[$clinic->id] ?? collect())->sum(fn (UsageRecord $record) => $record->quantity * $record->metric->costCents())) : null;

                return ['ulid' => $clinic->ulid, 'name' => $clinic->name, 'revenue_cents' => $paid, 'cost_cents' => $cost, 'margin_cents' => $cost === null ? null : $paid - $cost];
            })
            ->sortBy(fn (array $row) => $row['margin_cents'] ?? $row['revenue_cents'])->take($shown)->values()->all();

        return ['costs_known' => $costsKnown, 'clinics' => $clinics];
    }

    /** @return Collection<int, SubscriptionChange> each subscription's state at that moment (those that existed then) */
    private static function statesAt(CarbonImmutable $moment): Collection
    {
        return SubscriptionChange::query()->selectRaw('DISTINCT ON (subscription_id) *')->with('plan')
            ->where('changed_at', '<=', $moment)
            ->orderBy('subscription_id')->orderByDesc('changed_at')->orderByDesc('id')
            ->get();
    }
}
