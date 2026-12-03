<?php

namespace Tests\Feature;

use App\Actions\Access\InstallSystemRoles;
use App\Enums\Feature;
use App\Enums\PlatformRole;
use App\Enums\SubscriptionStatus;
use App\Enums\UsageMetric;
use App\Models\ConstantDetail;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\PlatformStaff;
use App\Models\Subscription;
use App\Models\UsageRecord;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PlatformConsoleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $owner = User::factory()->create();
        PlatformStaff::create(['user_id' => $owner->id, 'role' => PlatformRole::Owner]);
        $this->actingAs($owner);
    }

    public function test_the_overview_counts_revenue_from_paying_clinics_only(): void
    {
        $plan = Plan::factory()->create(['price_per_provider_cents' => 10000]);
        Subscription::factory()->for($plan)->create(['provider_seats' => 3]);                                  // $300
        Subscription::factory()->for($plan)->create(['provider_seats' => 1, 'status' => SubscriptionStatus::PastDue]); // $100
        $trial = Subscription::factory()->for($plan)->trialing(daysLeft: 2)->create();
        Subscription::factory()->for($plan)->cancelled()->create();
        UsageRecord::add(UsageMetric::AiMinutes, 42, $trial->organization_id);

        $this->get('/platform')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('platform/Dashboard')
            ->where('mrr_cents', 40000)
            ->where('kpis.0.value', 2)                                // paying: active + past due
            ->where('kpis.1.value', 1)                                // on trial
            ->where('attention.0.ulid', $trial->organization->ulid)   // trial ending soon
            ->where('attention.1.status.value', 'past_due')
            ->where('usage.series.ai_minutes.values.5', 42));        // this month
    }

    public function test_signing_a_clinic_up_creates_everything_it_needs_and_invites_the_admin(): void
    {
        Notification::fake();
        $plan = Plan::factory()->create(['trial_days' => 14]);

        $this->post('/platform/clinics', [
            'name' => 'Sunrise Family Clinic',
            'timezone' => 'America/Chicago',
            'location_name' => 'Main office',
            'admin_name' => 'Dana Admin',
            'admin_email' => 'Dana@Sunrise.test',
            'plan_id' => $plan->id,
            'provider_seats' => 4,
            'specialties' => ['behavioral_health', 'ophthalmology'],
        ])->assertRedirect();

        $clinic = Organization::where('name', 'Sunrise Family Clinic')->firstOrFail();
        $admin = User::where('email', 'dana@sunrise.test')->firstOrFail();
        $subscription = $clinic->currentSubscription;

        $this->assertSame(['Main office'], $clinic->locations()->pluck('name')->all());
        $this->assertEqualsCanonicalizing(['behavioral_health', 'ophthalmology'], $clinic->specialties()->pluck('code')->all());
        $this->assertSame(SubscriptionStatus::Trialing, $subscription->status);
        $this->assertSame(4, $subscription->provider_seats);
        $this->assertTrue($subscription->trial_ends_on->isSameDay(today()->addDays(14)));
        $this->assertTrue(ConstantDetail::where('organization_id', $clinic->id)->exists());
        $this->assertSame($clinic->id, $admin->clinics()->sole()->organization_id);
        $this->assertContains('settings.manage', $admin->permissionsIn($clinic->id));
        Notification::assertSentTo($admin, ResetPassword::class);
    }

    public function test_the_clinic_list_filters_by_subscription_status(): void
    {
        Subscription::factory()->trialing()->create(['organization_id' => Organization::factory()->create(['name' => 'Trial Clinic'])]);
        Subscription::factory()->create(['organization_id' => Organization::factory()->create(['name' => 'Paying Clinic'])]);

        $this->post('/platform/clinics/filter', ['status' => 'trialing'])->assertRedirect('/platform/clinics');

        $this->get('/platform/clinics')->assertInertia(fn (Assert $page) => $page
            ->component('platform/clinics/Index')
            ->has('clinics.data', 1)
            ->where('clinics.data.0.name', 'Trial Clinic'));
    }

    public function test_suspending_a_clinic_closes_it_to_its_staff(): void
    {
        $clinic = Organization::factory()->create();
        $this->patch("/platform/clinics/{$clinic->ulid}/status", ['is_active' => false])->assertRedirect();

        $this->assertFalse($clinic->fresh()->is_active);
        $this->signInToClinic($clinic);
        $this->get('/dashboard')->assertForbidden();
    }

    public function test_a_cancelled_subscription_stays_as_history_when_the_clinic_comes_back(): void
    {
        $subscription = Subscription::factory()->create();
        $clinic = $subscription->organization;
        $url = "/platform/clinics/{$clinic->ulid}/subscription";
        $change = fn (array $data) => $this->put($url, [
            'plan_id' => $subscription->plan_id, 'provider_seats' => 3, 'current_period_ends_on' => today()->addMonth()->toDateString(), ...$data,
        ]);

        $change(['status' => 'cancelled'])->assertSessionHasErrors('cancellation_reason');
        $change(['status' => 'cancelled', 'cancellation_reason' => 'Moved to another system'])->assertSessionHasNoErrors();
        $this->assertNotNull($subscription->fresh()->cancelled_at);

        $change(['status' => 'active'])->assertSessionHasNoErrors();

        $this->assertSame(2, $clinic->subscriptions()->count());
        $this->assertSame(SubscriptionStatus::Active, $clinic->currentSubscription()->sole()->status);
    }

    public function test_plans_are_edited_in_dollars_and_stored_in_cents(): void
    {
        $this->post('/platform/plans', [
            'code' => 'growth', 'name' => 'Growth', 'price_per_provider' => '249.50',
            'included_ai_minutes' => 400, 'included_sms_segments' => 600,
            'ai_minute_overage' => '0.25', 'sms_segment_overage' => '0.03',
            'trial_days' => 14, 'sort_order' => 10, 'is_active' => true,
            'features' => [Feature::VoiceAgent->value, Feature::SmsAgent->value],
        ])->assertSessionHasNoErrors();

        $plan = Plan::where('code', 'growth')->firstOrFail();
        $this->assertSame(24950, $plan->price_per_provider_cents);
        $this->assertSame(3, $plan->sms_segment_overage_cents);
        $this->assertTrue($plan->includes(Feature::VoiceAgent));

        $this->put('/platform/plans/growth', [...$plan->only('code', 'name', 'included_ai_minutes', 'included_sms_segments', 'trial_days', 'sort_order'),
            'price_per_provider' => 199, 'ai_minute_overage' => 0.2, 'sms_segment_overage' => 0.03, 'is_active' => true, 'features' => [Feature::SmsAgent->value],
        ])->assertSessionHasNoErrors();

        $this->assertFalse($plan->fresh()->load('features')->includes(Feature::VoiceAgent));
    }

    public function test_a_plan_clinics_are_on_keeps_its_price_but_not_its_name(): void
    {
        $plan = Subscription::factory()->create()->plan;
        $form = [...$plan->only('code', 'included_ai_minutes', 'included_sms_segments', 'trial_days', 'sort_order'),
            'name' => 'Growth (2026)', 'price_per_provider' => $plan->price_per_provider_cents / 100,
            'ai_minute_overage' => $plan->ai_minute_overage_cents / 100, 'sms_segment_overage' => $plan->sms_segment_overage_cents / 100, 'is_active' => true,
        ];

        $this->put("/platform/plans/{$plan->code}", [...$form, 'price_per_provider' => 1])->assertSessionHasErrors('price_per_provider');
        $this->put("/platform/plans/{$plan->code}", $form)->assertSessionHasNoErrors();

        $this->assertSame('Growth (2026)', $plan->fresh()->name);
    }

    public function test_online_payments_are_off_unless_turned_on(): void
    {
        $clinic = Subscription::factory()->trialing()->create()->organization;

        $this->get("/platform/clinics/{$clinic->ulid}")->assertInertia(fn (Assert $page) => $page->where('online_payments', false));

        config(['services.stripe.enabled' => true]);
        $this->get("/platform/clinics/{$clinic->ulid}")->assertInertia(fn (Assert $page) => $page->where('online_payments', true));
    }

    /** The runtime login sees no clinic before one is chosen: the console finds the clinic in the URL on its own connection. */
    public function test_the_console_looks_up_the_clinic_in_the_url_on_its_own_connection(): void
    {
        $clinic = Organization::factory()->create();
        config(['database.connections.platform_own' => config('database.connections.migrator'), 'database.platform' => 'platform_own']);
        DB::connection('platform_own')->setPdo(DB::connection()->getPdo());

        $lookups = [];
        DB::listen(function (QueryExecuted $query) use (&$lookups): void {
            if (str_contains($query->sql, 'from "organizations" where "ulid"')) {
                $lookups[] = $query->connectionName;
            }
        });

        $this->get(route('platform.clinics.show', $clinic))->assertOk();

        $this->assertNotEmpty($lookups);
        $this->assertSame(['platform_own'], array_values(array_unique($lookups)));
    }

    public function test_clinic_staff_cannot_open_the_console(): void
    {
        $this->signInToClinic(null, InstallSystemRoles::CLINIC_ADMIN);

        $this->get('/platform/clinics')->assertForbidden();
    }
}
