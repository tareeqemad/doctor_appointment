<?php

namespace App\Http\Controllers\Platform;

use App\Enums\Feature;
use App\Enums\SubscriptionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Platform\PlanRequest;
use App\Models\Plan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Platform → Plans: what the platform sells. */
class PlanController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('platform/Plans', [
            'plans' => Plan::query()
                ->with('features')
                ->withExists('subscriptions')
                ->withCount(['subscriptions as clinics_count' => fn (Builder $q) => $q->where('status', '<>', SubscriptionStatus::Cancelled)])
                ->orderBy('sort_order')
                ->get()
                ->map(fn (Plan $plan) => [
                    ...$plan->only('code', 'name', 'description', 'price_per_provider_cents', 'included_ai_minutes', 'included_sms_segments', 'ai_minute_overage_cents', 'sms_segment_overage_cents', 'trial_days', 'sort_order', 'is_active', 'clinics_count'),
                    'features' => $plan->features->pluck('feature'),
                    'has_prices_locked' => $plan->subscriptions_exists,
                ]),
            'features' => array_map(fn (Feature $feature) => ['value' => $feature->value, 'label' => $feature->label()], Feature::planGated()),
        ]);
    }

    public function store(PlanRequest $request): RedirectResponse
    {
        $this->save(new Plan, $request);

        return back()->with('success', 'Plan added.');
    }

    public function update(PlanRequest $request, Plan $plan): RedirectResponse
    {
        $this->save($plan, $request);

        return back()->with('success', 'Plan saved.');
    }

    private function save(Plan $plan, PlanRequest $request): void
    {
        DB::transaction(function () use ($plan, $request) {
            $plan->fill($request->planAttributes())->save();

            $plan->features()->whereNotIn('feature', $request->features())->delete();
            foreach ($request->features() as $feature) {
                $plan->features()->firstOrCreate(['feature' => $feature]);
            }
        });
    }
}
