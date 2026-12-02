<?php

namespace Tests\Feature;

use App\Enums\PlatformRole;
use App\Enums\SubscriptionStatus;
use App\Enums\UsageMetric;
use App\Models\Plan;
use App\Models\PlatformStaff;
use App\Models\Subscription;
use App\Models\SubscriptionChange;
use App\Models\UsageRecord;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** The platform console's growth figures, read from every state each subscription was in. */
class PlatformGrowthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $owner = User::factory()->create();
        PlatformStaff::create(['user_id' => $owner->id, 'role' => PlatformRole::Owner]);
        $this->actingAs($owner);
    }

    /** The database stamps each change with its own clock: here, the day the story says it happened. */
    private function on(string $day, \Closure $change): void
    {
        $change();
        DB::table('subscription_changes')->where('id', SubscriptionChange::max('id'))->update(['changed_at' => CarbonImmutable::parse($day)]);
    }

    public function test_the_database_keeps_every_state_of_a_subscription(): void
    {
        $subscription = Subscription::factory()->trialing(daysLeft: 10)->create();
        $subscription->update(['cancellation_reason' => 'nothing that matters here']);   // no state change: no new row
        $subscription->update(['status' => SubscriptionStatus::Active, 'trial_ends_on' => null]);

        $this->assertSame([SubscriptionStatus::Trialing, SubscriptionStatus::Active], SubscriptionChange::orderBy('id')->pluck('status')->all());
    }

    public function test_revenue_by_month_trials_that_became_paying_and_clinics_that_left(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-03-15 12:00'));
        $plan = Plan::factory()->create(['price_per_provider_cents' => 10000]);

        $this->on('2027-01-02', fn () => $kept = Subscription::factory()->for($plan)->trialing(daysLeft: 14)->create(['provider_seats' => 2]));
        $kept = Subscription::latest('id')->first();
        $this->on('2027-01-03', fn () => Subscription::factory()->for($plan)->trialing(daysLeft: 14)->create());
        $lost = Subscription::latest('id')->first();
        $this->on('2027-01-04', fn () => Subscription::factory()->for($plan)->create(['provider_seats' => 1]));   // paying from the start
        $left = Subscription::latest('id')->first();

        $this->on('2027-01-20', fn () => $kept->update(['status' => SubscriptionStatus::Active, 'trial_ends_on' => null]));                  // $200 a month from here
        $this->on('2027-01-21', fn () => $lost->update(['status' => SubscriptionStatus::Cancelled, 'cancelled_at' => now(), 'trial_ends_on' => null]));
        $this->on('2027-03-01', fn () => $left->update(['status' => SubscriptionStatus::Cancelled, 'cancelled_at' => now()]));

        $this->get('/platform')->assertInertia(fn (Assert $page) => $page
            ->where('revenue_by_month.months', ['Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec', 'Jan', 'Feb', 'Mar'])
            ->where('revenue_by_month.values', [0, 0, 0, 0, 0, 0, 0, 0, 0, 30000, 30000, 20000])
            ->where('kpis.2.value', '50%')->where('kpis.2.hint', '1 of 2 trials ended in the last year')
            ->where('kpis.3.value', '50%')->where('kpis.3.hint', '1 of 2 paying clinics left in 30 days'));
    }

    public function test_what_each_clinic_pays_against_what_its_use_costs_least_left_first(): void
    {
        $plan = Plan::factory()->create(['price_per_provider_cents' => 10000]);
        $busy = Subscription::factory()->for($plan)->create(['provider_seats' => 1]);   // pays $100
        $calm = Subscription::factory()->for($plan)->create(['provider_seats' => 2]);   // pays $200
        UsageRecord::add(UsageMetric::AiMinutes, 1000, $busy->organization_id);
        UsageRecord::add(UsageMetric::SmsSegments, 500, $busy->organization_id);

        $this->get('/platform')->assertInertia(fn (Assert $page) => $page->where('margins.costs_known', false)->where('margins.clinics.0.cost_cents', null));

        config(['services.usage_costs' => ['ai_minutes' => '9', 'sms_segments' => '0.8']]);
        $this->get('/platform')->assertInertia(fn (Assert $page) => $page
            ->where('margins.costs_known', true)
            ->where('margins.clinics.0', ['ulid' => $busy->organization->ulid, 'name' => $busy->organization->name, 'revenue_cents' => 10000, 'cost_cents' => 9400, 'margin_cents' => 600])
            ->where('margins.clinics.1.margin_cents', 20000)
            ->where('margins.clinics.1.ulid', $calm->organization->ulid));
    }
}
