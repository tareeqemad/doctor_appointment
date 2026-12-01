<?php

namespace App\Http\Controllers\Platform;

use App\Actions\Platform\CreateClinic;
use App\Enums\SubscriptionStatus;
use App\Enums\UsageMetric;
use App\Filters\ClinicFilter;
use App\Http\Controllers\Controller;
use App\Http\Requests\Platform\StoreClinicRequest;
use App\Http\Resources\Platform\ClinicResource;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\UsageRecord;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Number;
use Inertia\Inertia;
use Inertia\Response;

/** Platform → Clinics: every clinic on the platform, signing new ones up, suspending. */
class ClinicController extends Controller
{
    public function index(): Response
    {
        $filters = ClinicFilter::current();

        $query = Organization::query()
            ->with('latestSubscription.plan')
            ->withCount(['providers as active_providers_count' => fn (Builder $q) => $q->where('is_active', true)])
            ->filter($filters)
            ->orderBy('name')
            ->orderBy('id');

        return Inertia::render('platform/clinics/Index', [
            'clinics' => Inertia::scroll(fn () => ClinicResource::collection(
                (clone $query)->simplePaginate(config('ui.index.per_page'))
            ))->matchOn('data.ulid'),
            'total' => fn () => $query->count(),
            'filters' => $filters->values(),
            'statuses' => ClinicFilter::statusOptions(),
            'plans' => fn () => $this->planOptions(),
            'timezones' => config('ui.timezones'),
            'figures' => fn () => [
                ['label' => 'Clinics', 'value' => Organization::count()],
                ['label' => 'Suspended', 'value' => Organization::where('is_active', false)->count(), 'tone' => 'danger'],
                ['label' => 'Joined this month', 'value' => Organization::where('created_at', '>=', now()->startOfMonth())->count(), 'tone' => 'primary'],
            ],
        ]);
    }

    public function filter(Request $request): RedirectResponse
    {
        ClinicFilter::remember($request);

        return to_route('platform.clinics.index');
    }

    public function store(StoreClinicRequest $request, CreateClinic $createClinic): RedirectResponse
    {
        $clinic = $createClinic->handle($request->validated());

        return to_route('platform.clinics.show', $clinic)->with('success', "{$clinic->name} is on a free trial. The admin was emailed an invitation.");
    }

    public function show(Organization $organization): Response
    {
        $organization->load('currentSubscription', 'latestSubscription.plan', 'locations')
            ->loadCount([
                'providers as active_providers_count' => fn (Builder $q) => $q->where('is_active', true),
                'users as staff_count' => fn (Builder $q) => $q->where('organization_user.is_active', true),
            ]);

        $subscription = $organization->currentSubscription;

        return Inertia::render('platform/clinics/Show', [
            'clinic' => [
                ...ClinicResource::make($organization)->resolve(),
                'timezone' => config('ui.timezones')[$organization->timezone] ?? $organization->timezone,
                'staff_count' => $organization->staff_count,
                'locations' => $organization->locations->pluck('name'),
            ],
            'subscription' => $subscription ? [
                'plan_id' => $subscription->plan_id,
                'status' => $subscription->status->value,
                'provider_seats' => $subscription->provider_seats,
                'trial_ends_on' => $subscription->trial_ends_on?->toDateString(),
                'current_period_ends_on' => $subscription->current_period_ends_on->toDateString(),
                'cancellation_reason' => $subscription->cancellation_reason,
            ] : null,
            'usage' => $this->usageByMonth($organization),
            'plans' => $this->planOptions(),
            'statuses' => enum_options(SubscriptionStatus::class),
            'online_payments' => config('services.stripe.enabled'),
        ]);
    }

    /** Suspend (the clinic's staff can no longer sign in to it) or reactivate. */
    public function updateStatus(Request $request, Organization $organization): RedirectResponse
    {
        $organization->update(['is_active' => $request->validate(['is_active' => ['required', 'boolean']])['is_active']]);

        return back()->with('success', $organization->is_active ? "{$organization->name} is active again." : "{$organization->name} is suspended.");
    }

    /** @return list<array{value: int, label: string, detail: string, price_cents: int}> plans offered to new clinics */
    private function planOptions(): array
    {
        return Plan::where('is_active', true)->orderBy('sort_order')->get()
            ->map(fn (Plan $plan) => [
                'value' => $plan->id,
                'label' => $plan->name,
                'detail' => Number::currency($plan->price_per_provider_cents / 100, 'USD').' per provider',
                'price_cents' => $plan->price_per_provider_cents,
            ])
            ->all();
    }

    /** @return list<array{month: string, values: array<string, int>}> the last six months, newest first */
    private function usageByMonth(Organization $organization): array
    {
        $records = UsageRecord::where('organization_id', $organization->id)
            ->where('month_starts_on', '>=', now()->startOfMonth()->subMonths(5)->toDateString())
            ->get()
            ->groupBy(fn (UsageRecord $record) => $record->month_starts_on->toDateString());

        return collect(range(0, 5))->map(function (int $monthsAgo) use ($records) {
            $month = now()->startOfMonth()->subMonths($monthsAgo);
            $rows = $records->get($month->toDateString(), collect());

            return [
                'month' => $month->format('M Y'),
                'values' => collect(UsageMetric::cases())->mapWithKeys(fn (UsageMetric $metric) => [
                    $metric->value => (int) $rows->firstWhere('metric', $metric)?->quantity,
                ])->all(),
            ];
        })->all();
    }
}
