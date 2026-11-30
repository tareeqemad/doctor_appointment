<?php

namespace App\Http\Controllers\Platform;

use App\Enums\SubscriptionStatus;
use App\Enums\UsageMetric;
use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\Subscription;
use App\Models\UsageRecord;
use Inertia\Inertia;
use Inertia\Response;

/** Platform overview: revenue, clinics by subscription status, trials ending, payments failing, usage. */
class DashboardController extends Controller
{
    /** Trials ending within this many days are listed. */
    private const TRIAL_WARNING_DAYS = 7;

    public function __invoke(): Response
    {
        $current = Subscription::query()
            ->where('status', '<>', SubscriptionStatus::Canceled)
            ->with('plan', 'organization')
            ->get();

        $count = fn (SubscriptionStatus $status) => $current->where('status', $status)->count();
        $clinicRow = fn (Subscription $subscription) => [
            'ulid' => $subscription->organization->ulid,
            'name' => $subscription->organization->name,
            'plan' => $subscription->plan->name,
            'date' => ($subscription->status === SubscriptionStatus::Trialing ? $subscription->trial_ends_on : $subscription->current_period_ends_on)->format('M j'),
        ];

        return Inertia::render('platform/Dashboard', [
            'mrr_cents' => $current->sum(fn (Subscription $subscription) => $subscription->monthlyRevenueCents()),
            'stats' => [
                ['label' => 'Paying clinics', 'value' => $count(SubscriptionStatus::Active) + $count(SubscriptionStatus::PastDue), 'icon' => 'ti ti-building-hospital', 'color' => 'success', 'hint' => Organization::where('created_at', '>=', now()->startOfMonth())->count().' new this month'],
                ['label' => 'On trial', 'value' => $count(SubscriptionStatus::Trialing), 'icon' => 'ti ti-hourglass', 'color' => 'info', 'hint' => 'Free for now'],
                ['label' => 'Past due', 'value' => $count(SubscriptionStatus::PastDue), 'icon' => 'ti ti-alert-triangle', 'color' => 'danger', 'hint' => 'Payment failing'],
                ['label' => 'Canceled', 'value' => Subscription::where('canceled_at', '>=', now()->subDays(30))->count(), 'icon' => 'ti ti-user-x', 'color' => 'warning', 'hint' => 'Last 30 days'],
            ],
            'trials_ending' => $current
                ->where('status', SubscriptionStatus::Trialing)
                ->filter(fn (Subscription $subscription) => $subscription->trial_ends_on->lte(today()->addDays(self::TRIAL_WARNING_DAYS)))
                ->sortBy('trial_ends_on')
                ->map($clinicRow)
                ->values(),
            'past_due' => $current->where('status', SubscriptionStatus::PastDue)->map($clinicRow)->values(),
            'usage' => array_map(fn (UsageMetric $metric) => [
                'label' => $metric->label(),
                'value' => (int) UsageRecord::where('metric', $metric)->where('month_starts_on', now()->startOfMonth()->toDateString())->sum('quantity'),
            ], UsageMetric::cases()),
        ]);
    }
}
