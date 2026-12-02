<?php

namespace App\Http\Controllers\Platform;

use App\Enums\ClinicHealth;
use App\Enums\SubscriptionStatus;
use App\Enums\UsageMetric;
use App\Http\Controllers\Controller;
use App\Models\DataImport;
use App\Models\Organization;
use App\Models\Subscription;
use App\Models\UsageRecord;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Platform overview: revenue (and where it comes from), clinics by subscription state,
 * the clinics that need someone to act now (a trial ending, a payment failing, an import stuck),
 * and six months of metered usage.
 */
class DashboardController extends Controller
{
    /** Trials ending within this many days need a call. */
    private const TRIAL_WARNING_DAYS = 7;

    private const USAGE_MONTHS = 6;

    public function __invoke(): Response
    {
        $current = Subscription::query()
            ->where('status', '<>', SubscriptionStatus::Cancelled)
            ->with('plan', 'organization')
            ->get();

        $count = fn (SubscriptionStatus ...$statuses) => $current->whereIn('status', $statuses)->count();
        $mrr = $current->sum(fn (Subscription $subscription) => $subscription->monthlyRevenueCents());
        $trialsEnding = $current->filter(fn (Subscription $s) => $s->status === SubscriptionStatus::Trialing && $s->trial_ends_on->lte(today()->addDays(self::TRIAL_WARNING_DAYS)));

        return Inertia::render('platform/Dashboard', [
            'mrr_cents' => $mrr,
            'paying_count' => $count(...SubscriptionStatus::paying()),
            'revenue_by_plan' => $current
                ->filter(fn (Subscription $s) => $s->monthlyRevenueCents() > 0)
                ->groupBy(fn (Subscription $s) => $s->plan->name)
                ->map(fn ($subscriptions, $plan) => ['label' => $plan, 'value' => $subscriptions->sum(fn (Subscription $s) => $s->monthlyRevenueCents())])
                ->values(),
            'kpis' => [
                ['label' => 'Paying clinics', 'value' => $count(...SubscriptionStatus::paying()), 'hint' => Organization::where('created_at', '>=', now()->startOfMonth())->count().' joined this month'],
                ['label' => 'On trial', 'value' => $count(SubscriptionStatus::Trialing), 'hint' => $trialsEnding->count().' end within '.self::TRIAL_WARNING_DAYS.' days'],
                ['label' => 'Past due', 'value' => $count(SubscriptionStatus::PastDue), 'hint' => 'Payment failing'],
                ['label' => 'Cancelled', 'value' => Subscription::where('cancelled_at', '>=', now()->subDays(30))->count(), 'hint' => 'Last 30 days'],
            ],
            'attention' => $trialsEnding
                ->sortBy('trial_ends_on')
                ->concat($current->where('status', SubscriptionStatus::PastDue))
                ->map(fn (Subscription $s) => [
                    'ulid' => $s->organization->ulid,
                    'name' => $s->organization->name,
                    'plan' => $s->plan->name,
                    'status' => badge($s->status),
                    'reason' => $s->status === SubscriptionStatus::Trialing
                        ? 'Trial ends '.$s->trial_ends_on->format('M j')
                        : 'Payment due since '.$s->current_period_ends_on->format('M j'),
                    'monthly_cents' => $s->listPriceCents(),
                ])
                ->values()
                // an import that stopped or hangs: the clinic is waiting on it
                ->concat(Organization::whereIn('id', DataImport::stuck()->select('organization_id'))->with('currentSubscription.plan')->orderBy('name')->get()
                    ->map(fn (Organization $clinic) => [
                        'ulid' => $clinic->ulid,
                        'name' => $clinic->name,
                        'plan' => $clinic->currentSubscription?->plan->name,
                        'status' => badge(ClinicHealth::NeedsHelp),
                        'reason' => 'An import from their old system is stuck',
                        'monthly_cents' => $clinic->currentSubscription?->listPriceCents() ?? 0,
                    ])),
            'usage' => $this->usageByMonth(),
        ]);
    }

    /** @return array{months: list<string>, series: array<string, array{name: string, values: list<int>}>} all clinics */
    private function usageByMonth(): array
    {
        $months = UsageRecord::monthlyTotals(self::USAGE_MONTHS);

        return [
            'months' => $months->map(fn (array $month) => $month['month']->format('M'))->all(),
            'series' => collect(UsageMetric::cases())->mapWithKeys(fn (UsageMetric $metric) => [$metric->value => [
                'name' => $metric->label(),
                'values' => $months->map(fn (array $month) => $month['values'][$metric->value])->all(),
            ]])->all(),
        ];
    }
}
